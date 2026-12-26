<?php

namespace App\Modules\Demo\Services;

use App\Modules\Accounts\Services\AutoPoster;
use App\Modules\Core\Models\Setting;
use App\Modules\Demo\Support\Demo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * পুরো সফটওয়্যারে ডেমো তথ্য। আসল সার্ভিসগুলোই (বিল, পেমেন্ট, স্টক, বেতন …) পুরোনো তারিখে চালানো হয়, তাই সব হিসাব মেলে।
 * মাঝপথে ভুল হলে যতটুকু হয়েছে তা মুছে আগের অবস্থায় ফেরে।
 */
final class DemoSeeder
{
    private const PARTS = [Parts\Office::class, Parts\Website::class, Parts\Stock::class, Parts\Staff::class, Parts\Money::class, Parts\Customers::class, Parts\Support::class, Parts\Network::class];

    public function __construct(private DemoCleaner $cleaner) {}

    public function run(string $password, int $months, callable $progress): DemoWorld
    {
        $world = new DemoWorld($password, $months);
        app()->instance(DemoWorld::class, $world);
        $manifest = ['from' => $world->start->toDateTimeString(), 'before' => DemoCleaner::marks(), 'started_at' => $world->now->toDateTimeString()];
        $known = DB::table('notifications')->pluck('id')->flip();
        $this->save($manifest);
        [$queue, $user] = [config('queue.default'), Auth::guard('web')->hasUser() ? Auth::guard('web')->user() : null];
        config(['queue.default' => 'null']); // রাউটার, SMS, Telegram: কোনো কাজই লাইনে জমা হয় না
        $error = null;
        try {
            Carbon::setTestNow($world->start->copy()->setTime(9, 0));
            $parts = array_map(fn ($part) => app($part), self::PARTS);
            AutoPoster::holding(function () use ($parts, $world, $progress) {
                DB::transaction(fn () => array_map(fn ($part) => $part->build(), $parts));
                $world->play($progress);
            });
            app(AutoPoster::class)->sync(); // কোথায় পর্যন্ত জার্নাল হয়েছে তা লেখা
            Parts\Website::settleSms($manifest['before']['notification_logs']);
        } catch (Throwable $e) {
            $error = $e;
        } finally {
            Carbon::setTestNow();
            config(['queue.default' => $queue]);
            app()->forgetInstance(DemoWorld::class);
            $user ? Auth::guard('web')->setUser($user) : Auth::guard('web')->forgetUser();
        }
        $manifest += ['settings' => $world->settings, 'images' => $world->images, 'notifications' => $this->notifications($known->all(), $world)];
        if ($error) {
            $this->cleaner->plan($manifest);
            $this->cleaner->run($manifest);
            throw $error;
        }
        $this->save($manifest + ['after' => DemoCleaner::marks()]);
        Cache::flush();

        return $world;
    }

    private function save(array $manifest): void
    {
        Setting::withoutEvents(fn () => Setting::put(Demo::GROUP, 'manifest', $manifest));
    }

    /** ডেমো ইউজার ছাড়া অন্যদের (মালিকের) বেলে যা গেছে: শুধু শেষ ১৫টা থাকে @return list<string> */
    private function notifications(array $known, DemoWorld $world): array
    {
        $mine = DB::table('notifications')->whereNotIn('notifiable_id', array_map(fn ($u) => $u->id, array_values($world->users)))->orderByDesc('created_at')->pluck('id')->reject(fn ($id) => isset($known[$id]))->values();
        foreach ($mine->slice(15)->chunk(500) as $ids) {
            DB::table('notifications')->whereIn('id', $ids)->delete();
        }

        return $mine->take(15)->all();
    }
}
