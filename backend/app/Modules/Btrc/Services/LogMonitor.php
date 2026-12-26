<?php

namespace App\Modules\Btrc\Services;

use App\Modules\Btrc\Models\LogArchive;
use App\Modules\Btrc\Models\LogSource;
use App\Modules\Btrc\Services\Store\LogStore;
use App\Modules\Btrc\Support\BtrcSettings;
use App\Modules\Demo\Support\Demo;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use Illuminate\Support\Facades\Cache;

/** লগ ঠিকমতো আসছে কি না, আর কত জায়গা লাগবে */
class LogMonitor
{
    private const SYSLOG_QUIET_HOURS = 24;

    public function __construct(private AlertCenter $alerts, private LogStore $store) {}

    public function check(): void
    {
        $on = (bool) BtrcSettings::get('collector');
        $running = Collector::running();
        $this->set('btrc:collector', $on && ! $running, Alert::CRITICAL, 'BTRC লগ নেওয়া বন্ধ: লগ সংগ্রহের প্রোগ্রাম (logs:listen) চলছে না। এই সময়ের লগ পাওয়া যাবে না।');

        $stale = (int) BtrcSettings::get('stale_minutes');
        foreach (LogSource::all() as $source) {
            // সদ্য যোগ হওয়া ডিভাইসকে সেটিং বসানোর সময় দেওয়া
            $new = $source->created_at->gt(now()->subHour());
            $watch = $on && $running && $source->is_active && ! $new && ! Demo::device($source->ip);
            $since = fn ($at) => $at ? 'শেষ এসেছে '.$at->format('d-m-Y H:i') : 'একবারও আসেনি';
            $noNat = $source->expects_nat && (! $source->nat_at || $source->nat_at->lt(now()->subMinutes($stale)));
            $quiet = ! $source->syslog_at || $source->syslog_at->lt(now()->subHours(self::SYSLOG_QUIET_HOURS));
            $this->set("btrc:nat:{$source->id}", $watch && $noNat, Alert::CRITICAL, "BTRC: {$source->name} থেকে NAT লগ আসছে না ({$since($source->nat_at)})");
            $this->set("btrc:syslog:{$source->id}", $watch && $quiet, Alert::WARNING, "BTRC: {$source->name} থেকে syslog আসছে না ({$since($source->syslog_at)})");
        }

        [$free, $total] = $this->disk();
        $percent = $total ? $free / $total * 100 : 100;
        $this->set('btrc:disk', $on && $percent < 20, $percent < 10 ? Alert::CRITICAL : Alert::WARNING, 'BTRC: লগ রাখার ডিস্কে জায়গা কম, খালি '.round($percent).'%');
    }

    private function set(string $key, bool $bad, string $severity, string $message): void
    {
        $bad ? $this->alerts->raise($key, 'btrc_log', $severity, $message) : $this->alerts->resolve($key);
    }

    public function status(): array
    {
        $beat = Cache::get(Collector::HEARTBEAT);

        return ['enabled' => (bool) BtrcSettings::get('collector'), 'running' => Collector::running(), 'dropped' => $beat['dropped'] ?? 0, 'waiting' => $beat['waiting'] ?? 0,
            'store' => BtrcSettings::get('store'), 'last_archive' => LogArchive::max('date'), 'problems' => LogArchive::whereNotNull('problem')->count(),
            'alerts' => Alert::active()->where('type', 'btrc_log')->count()];
    }

    /** কত জায়গা লাগছে, আর এভাবে চললে মোট কত লাগবে */
    public function storage(): array
    {
        [$free, $total] = $this->disk();
        $days = LogArchive::whereDate('date', '>=', today()->subDays(30))->selectRaw('date, SUM(size_bytes) AS bytes, SUM(row_count) AS n')->groupBy('date')->toBase()->get();
        $perDay = $days->count() ? $days->sum('bytes') / $days->count() : 0;
        $nat = $this->store->size('nat');
        $syslog = $this->store->size('syslog');
        $oldest = $this->store->oldest('nat') ?? $this->store->oldest('syslog');
        $hotDays = $oldest ? max(1, (int) $oldest->diffInDays(today()) + 1) : 0;
        $hot = (int) $nat['bytes'] + (int) $syslog['bytes'];
        $need = ($hotDays ? $hot / $hotDays : 0) * BtrcSettings::get('hot_days') + $perDay * BtrcSettings::get('archive_days');

        return ['disk_free' => $free, 'disk_total' => $total, 'nat_rows' => $nat['rows'], 'syslog_rows' => $syslog['rows'], 'database_bytes' => $hot, 'hot_days_kept' => $hotDays,
            'archive_bytes' => (int) LogArchive::whereNull('deleted_at')->sum('size_bytes'), 'archive_per_day' => (int) $perDay, 'rows_per_day' => $days->count() ? (int) ($days->sum('n') / $days->count()) : 0,
            'needed_bytes' => (int) $need, 'measured_days' => $days->count()];
    }

    /** @return array{0: int, 1: int} খালি ও মোট */
    private function disk(): array
    {
        $path = BtrcSettings::archivePath();
        while (! is_dir($path) && dirname($path) !== $path) {
            $path = dirname($path);
        }

        return [(int) @disk_free_space($path), (int) @disk_total_space($path)];
    }
}
