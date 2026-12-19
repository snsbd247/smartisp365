<?php

namespace App\Modules\Monitoring\Services;

use App\Modules\Backup\Services\BackupService;
use App\Modules\Monitoring\Models\ServerMetric;
use App\Modules\Monitoring\Support\DatabaseWatch;
use App\Modules\Monitoring\Support\Probe;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use App\Modules\Notification\Services\Telegram;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Throwable;

/** প্রতি ৫ মিনিটে সার্ভারের অবস্থা দেখা, server_metrics এ লেখা, সমস্যা হলে অ্যালার্ট */
class HealthMonitor
{
    public const INTERVAL_MINUTES = 5;

    private const STREAKS = 'health.streaks';

    /** @var list<array{type: string, target: ?string, level: string, value: ?string, message: ?string}> */
    private array $results = [];

    public function __construct(
        private Probe $probe,
        private AlertCenter $alerts,
        private DatabaseWatch $databaseWatch,
        private BackupService $backups,
        private Telegram $telegram,
    ) {}

    public function run(): ServerMetric
    {
        $this->results = [];
        $this->recordDowntime();

        $system = [];
        $this->check('cpu', function () use (&$system) {
            $system = $this->probe->system();
            $this->percent('cpu', $system['cpu'], $system['cpu'].'%', "CPU টানা ১০ মিনিটের বেশি {$system['cpu']}% ব্যস্ত");
        });
        $this->check('memory', function () use (&$system) {
            if (! $system) {
                $this->add('memory', 'unknown');

                return;
            }
            $percent = (int) round($system['memory_used'] / $system['memory_total'] * 100);
            $system['memory'] = $percent;
            $this->percent('memory', $percent, $this->usage($system['memory_used'], $system['memory_total'], $percent), "RAM {$percent}% ভরে গেছে");
        });
        $this->check('disk', function () {
            foreach ($this->probe->disks() as $name => $disk) {
                $percent = (int) floor($disk['used'] / $disk['total'] * 100);
                $free = Number::fileSize($disk['total'] - $disk['used'], 1);
                $this->percent('disk', $percent, $this->usage($disk['used'], $disk['total'], $percent), "ডিস্ক {$name} {$percent}% ভরে গেছে, খালি আছে {$free}", $name);
            }
        });
        $this->check('web', function () {
            $this->add('web', 'ok', $this->probe->web().' ms');
        }, 'ওয়েব সার্ভার (Apache) সাড়া দিচ্ছে না');
        $this->check('connections', function () {
            ['used' => $used, 'max' => $max] = $this->probe->connections();
            $percent = (int) round($used / $max * 100);
            $this->percent('connections', $percent, "{$used} / {$max}", "ডাটাবেসের সংযোগ প্রায় শেষ: {$max}টির মধ্যে {$used}টি ব্যবহার হচ্ছে");
        });
        $this->check('internet', function () {
            $up = $this->probe->internet();
            $this->add('internet', $up ? 'ok' : Alert::CRITICAL, null, $up ? null : 'সার্ভার থেকে ইন্টারনেটে যাওয়া যাচ্ছে না');
        });
        $this->check('clock', $this->checkClock(...));
        $this->check('queue', $this->checkQueue(...));
        $this->check('failed_jobs', function () {
            $count = DB::table('failed_jobs')->where('failed_at', '>', now()->subDay())->count();
            $this->add('failed_jobs', $count ? Alert::WARNING : 'ok', (string) $count, "গত ২৪ ঘণ্টায় {$count}টি ব্যাকগ্রাউন্ড কাজ ব্যর্থ হয়েছে");
        });
        $this->check('backup', function () {
            $last = $this->backups->lastSuccess()?->started_at->format('d-m-Y h:i A');
            $this->add('backup', $last === null ? 'off' : ($this->backups->isStale() ? Alert::CRITICAL : 'ok'), $last, "শেষ সফল ব্যাকআপ {$last}, এরপর আর হয়নি");
        });

        $this->applyAlerts();
        $metric = ServerMetric::create([
            'checked_at' => now(), 'cpu_percent' => $system['cpu'] ?? null, 'memory_percent' => $system['memory'] ?? null,
            'results' => $this->results,
        ]);
        ServerMetric::where('checked_at', '<', now()->subDays(config('monitoring.metric_days')))->delete();
        Alert::where('status', 'resolved')->where('resolved_at', '<', now()->subDays(config('monitoring.alert_days')))->delete();

        $this->telegram->syncFile();
        $this->alerts->flush();

        return $metric;
    }

    /** আগের চেকের পর লম্বা ফাঁক = সার্ভার বা ডাটাবেস বন্ধ ছিল */
    private function recordDowntime(): void
    {
        if ($outage = $this->databaseWatch->takeOutage()) {
            $this->alerts->recordPast('server:database', 'database', 'ডাটাবেস (MySQL) চলছিল না', $outage['since'], $outage['notified']);

            return;
        }
        $last = ServerMetric::latest('id')->first()?->checked_at;
        if ($last && $last->lt(now()->subMinutes(self::INTERVAL_MINUTES * 3 + 1))) {
            $this->alerts->recordPast('server:down', 'server_down', 'সার্ভার বা এর স্বয়ংক্রিয় কাজ বন্ধ ছিল', $last);
        }
    }

    private function checkClock(): void
    {
        $offset = $this->probe->clockOffset();
        if ($offset === null) {
            $this->add('clock', 'unknown');

            return;
        }
        $seconds = abs($offset);
        $level = match (true) {
            $seconds >= config('monitoring.clock.critical') => Alert::CRITICAL,
            $seconds >= config('monitoring.clock.warning') => Alert::WARNING,
            default => 'ok',
        };
        $direction = $offset > 0 ? 'পিছিয়ে' : 'এগিয়ে';
        $this->add('clock', $level, sprintf('%+.1f s', -$offset), sprintf('সার্ভারের ঘড়ি %.1f সেকেন্ড %s আছে (2FA ও লগের সময় ভুল হবে)', $seconds, $direction));
    }

    private function checkQueue(): void
    {
        $waiting = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', now()->timestamp);
        $count = (clone $waiting)->count();
        $minutes = $count ? intdiv(now()->timestamp - (int) (clone $waiting)->min('available_at'), 60) : 0;
        $late = $minutes >= config('monitoring.queue_wait_minutes');
        $this->add('queue', $late ? Alert::WARNING : 'ok', (string) $count, "{$count}টি ব্যাকগ্রাউন্ড কাজ {$minutes} মিনিট ধরে আটকে আছে");
    }

    /** একটা চেকের এররে বাকিগুলো থামে না। $failMessage দিলে এরর মানেই সমস্যা, না দিলে "জানা যায়নি"। */
    private function check(string $type, callable $run, ?string $failMessage = null): void
    {
        try {
            $run();
        } catch (Throwable $e) {
            if ($failMessage) {
                $this->add($type, Alert::CRITICAL, null, $failMessage.': '.mb_substr($e->getMessage(), 0, 200));
            } else {
                report($e);
                $this->add($type, 'unknown', null, mb_substr($e->getMessage(), 0, 200));
            }
        }
    }

    private function percent(string $type, int $percent, string $value, string $message, ?string $target = null): void
    {
        ['warning' => $warning, 'critical' => $critical] = config("monitoring.{$type}");
        // সীমার কাছে ওঠানামায় বারবার বার্তা না যায়, তাই ঠিক হওয়া ধরতে ৩% নিচে নামতে হয়
        if ($percent < $warning && $percent >= $warning - 3 && $this->alerts->isActive($this->key($type, $target))) {
            $warning = $percent;
        }
        $level = $percent >= $critical ? Alert::CRITICAL : ($percent >= $warning ? Alert::WARNING : 'ok');
        $this->add($type, $level, $value, $message, $target);
    }

    private function add(string $type, string $level, ?string $value = null, ?string $message = null, ?string $target = null): void
    {
        $this->results[] = [
            'type' => $type, 'target' => $target, 'level' => $level, 'value' => $value,
            'message' => in_array($level, ['ok', 'off'], true) ? null : $message,
        ];
    }

    private function applyAlerts(): void
    {
        $streaks = Cache::get(self::STREAKS, []);
        foreach ($this->results as $result) {
            $key = $this->key($result['type'], $result['target']);
            if ($result['level'] === 'unknown') {
                continue; // না জেনে অ্যালার্ট দেওয়া বা বন্ধ করা কোনোটাই না
            }
            if (in_array($result['level'], ['ok', 'off'], true)) {
                unset($streaks[$key]);
                $this->alerts->resolve($key);

                continue;
            }
            $streaks[$key] = ($streaks[$key] ?? 0) + 1;
            if ($streaks[$key] >= config("monitoring.{$result['type']}.after", 1)) {
                $this->alerts->raise($key, $result['type'], $result['level'], $result['message']);
            }
        }
        Cache::forever(self::STREAKS, $streaks);
    }

    private function key(string $type, ?string $target): string
    {
        return 'server:'.$type.($target === null ? '' : ':'.$target);
    }

    private function usage(int $used, int $total, int $percent): string
    {
        return sprintf('%.1f / %.1f GB (%d%%)', $used / 1024 ** 3, $total / 1024 ** 3, $percent);
    }
}
