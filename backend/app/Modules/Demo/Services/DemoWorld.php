<?php

namespace App\Modules\Demo\Services;

use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Accounts\Services\AutoPoster;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Demo\Support\Demo;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * ডেমোর ঘড়ি ও ভাগাভাগি করা জিনিস। প্রতিটা অংশ (Parts/) on() দিয়ে বলে কোন দিন কখন কী হবে;
 * play() সময় ধরে একটার পর একটা চালায়, তাই বিল, রসিদ, জার্নাল, অডিট সব নিজের তারিখেই লেখা হয়।
 */
final class DemoWorld
{
    public Carbon $start;

    /** আসল এখন; এর পরের কিছু হয় না */
    public Carbon $now;

    public User $admin;

    /** @var array<string, User> */
    public array $users = [];

    /** নাম দিয়ে রাখা মডেল: `package.home20`, `area.3` … @var array<string, mixed> */
    public array $things = [];

    /** @var list<array{group: string, key: string, had: bool, old: mixed, new: mixed}> */
    public array $settings = [];

    /** @var list<string> cms ফোল্ডারের ছবি */
    public array $images = [];

    /** @var array<string, list<array{0: int, 1: int, 2: callable}>> দিন => কাজ */
    private array $events = [];

    private int $sequence = 0;

    public function __construct(public string $password, int $months)
    {
        $this->now = Carbon::now()->subMinute()->startOfSecond();
        $this->start = $this->now->copy()->startOfMonth()->subMonths(max(1, $months) - 1);
        mt_srand(365);
    }

    // ── ঘড়ি ────────────────────────────────────────────

    public function on(CarbonInterface $at, callable $work): void
    {
        if ($at->lte($this->now)) {
            $this->events[$at->toDateString()][] = [$at->getTimestamp(), $this->sequence++, $work];
        }
    }

    /** প্রতি মাসের এই তারিখে */
    public function monthly(int $day, string $time, callable $work): void
    {
        for ($month = $this->start->copy(); $month->lte($this->now); $month->addMonth()) {
            $this->on($month->copy()->day(min($day, $month->daysInMonth))->setTimeFromTimeString($time), $work);
        }
    }

    public function daily(string $time, callable $work): void
    {
        for ($day = $this->start->copy(); $day->lte($this->now); $day->addDay()) {
            $this->on($day->copy()->setTimeFromTimeString($time), $work);
        }
    }

    public function play(callable $progress): void
    {
        for ($day = $this->start->copy(); $day->toDateString() <= $this->now->toDateString(); $day->addDay()) {
            $key = $day->toDateString();
            DB::beginTransaction();
            try {
                while (! empty($this->events[$key])) {
                    usort($this->events[$key], fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
                    [$at, , $work] = array_shift($this->events[$key]);
                    $time = Carbon::createFromTimestamp($at, config('app.timezone'));
                    Carbon::setTestNow($time);
                    $this->as($this->admin);
                    $work($time->copy());
                    app(AutoPoster::class)->postHeld();
                }
                DB::commit();
            } catch (Throwable $e) {
                DB::rollBack();
                throw $e;
            }
            $progress($key);
        }
        Carbon::setTestNow();
    }

    // ── ছোট সাহায্য ──────────────────────────────────────

    public function as(User $user): User
    {
        Auth::guard('web')->setUser($user);

        return $user;
    }

    public function chance(int $percent): bool
    {
        return mt_rand(1, 100) <= $percent;
    }

    public function pick(array $list): mixed
    {
        return array_values($list)[mt_rand(0, count($list) - 1)];
    }

    public function code(int $length): string
    {
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[mt_rand(0, 31)];
        }

        return $out;
    }

    public function mac(string $vendor = 'A4:9B:4F'): string
    {
        return sprintf('%s:%02X:%02X:%02X', $vendor, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
    }

    public function mobile(int $n): string
    {
        return Demo::MOBILE.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    public function money(string $type): MoneyAccount
    {
        return $this->things["money.{$type}"] ??= MoneyAccount::where('type', $type)->orderBy('id')->firstOrFail();
    }

    /** সেটিং বদল; demo:clear আগেরটা ফেরত দেয় */
    public function setting(string $group, string $key, mixed $value): void
    {
        $had = array_key_exists($key, Setting::group($group));
        $this->settings[] = ['group' => $group, 'key' => $key, 'had' => $had, 'old' => Setting::get($group, $key), 'new' => $value];
        Setting::put($group, $key, $value);
    }

    /** ওয়েবসাইটের জন্য রঙিন ছবি; $kind: banner / post */
    public function image(string $text, array $from, array $to, int $width, int $height): string
    {
        $file = $this->picture($text, $from, $to, $width, $height);
        $name = Str::random(32).'.jpg';
        Storage::disk('local')->put("cms/{$name}", $file);

        return $this->images[] = $name;
    }

    /** ছবির ফাইল (JPEG); ভেতরে কোনো আসল মানুষের ছবি বা তথ্য নেই */
    public function picture(string $text, array $from, array $to, int $width, int $height): string
    {
        $im = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y++) {
            $p = $y / $height;
            imageline($im, 0, $y, $width, $y, imagecolorallocate($im, ...array_map(fn ($i) => (int) ($from[$i] + ($to[$i] - $from[$i]) * $p), [0, 1, 2])));
        }
        $soft = imagecolorallocatealpha($im, 255, 255, 255, 110);
        for ($i = 0; $i < 9; $i++) {
            $size = (int) ($height * (0.3 + 0.16 * $i));
            imageellipse($im, (int) ($width * 0.82), (int) ($height * 0.5), $size, $size, $soft);
        }
        $small = imagecreatetruecolor(max(1, strlen($text) * 9), 16);
        imagefill($small, 0, 0, imagecolorallocate($small, ...$from));
        imagecolortransparent($small, imagecolorallocate($small, ...$from));
        imagestring($small, 5, 0, 0, $text, imagecolorallocate($small, 255, 255, 255));
        $scale = max(1, (int) ($width / 420));
        imagecopyresized($im, $small, (int) ($width * 0.06), (int) ($height * 0.45), 0, 0, imagesx($small) * $scale, 16 * $scale, imagesx($small), 16);
        ob_start();
        imagejpeg($im, null, 85);

        return (string) ob_get_clean();
    }
}
