<?php

namespace App\Modules\Btrc\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Btrc\Jobs\ConfigureLogSource;
use App\Modules\Btrc\Models\LogArchive;
use App\Modules\Btrc\Models\LogLookup;
use App\Modules\Btrc\Models\LogSource;
use App\Modules\Btrc\Services\ArchiveService;
use App\Modules\Btrc\Services\Collector;
use App\Modules\Btrc\Services\LogMonitor;
use App\Modules\Btrc\Services\SourceService;
use App\Modules\Btrc\Services\Store\ClickHouseStore;
use App\Modules\Btrc\Services\Store\LogStore;
use App\Modules\Btrc\Support\BtrcSettings;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Xlsx;
use App\Modules\Customer\Models\Customer;
use App\Modules\Notification\Models\Alert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** Studio → BTRC লগ → লগ সোর্স, আর্কাইভ, syslog, মাসিক রিপোর্ট ও সেটিংস */
class LogController extends Controller
{
    use ApiResponse;

    public function __construct(private LogMonitor $monitor, private LogStore $store) {}

    public function sources(SourceService $sources): JsonResponse
    {
        $sources->sync();
        $rows = LogSource::with(['router:id,mode,name', 'device:id,type,name'])->orderBy('name')->get()->map(fn (LogSource $s) => $s->only(['id', 'name', 'ip', 'is_active', 'expects_nat', 'syslog_count', 'nat_count', 'config_status', 'config_error', 'router_id']) + [
            'type' => $s->router_id ? 'router' : ($s->device?->type ?? 'other'), 'controls' => $s->router?->mode === 'control',
            'syslog_at' => $s->syslog_at?->toIso8601String(), 'nat_at' => $s->nat_at?->toIso8601String(), 'config_at' => $s->config_at?->toIso8601String()]);

        return $this->ok(['sources' => $rows, 'status' => $this->monitor->status(), 'server' => SourceService::server(),
            'unknown' => collect(Cache::get(Collector::UNKNOWN, []))->map(fn ($r, $ip) => ['ip' => $ip] + $r)->values(),
            'scripts' => ['router' => SourceService::script(true), 'router_syslog' => SourceService::script(false)]]);
    }

    public function storeSource(Request $request): JsonResponse
    {
        LogSource::create($this->source($request));

        return $this->ok(null, 'লগ সোর্স যোগ হয়েছে', [], 201);
    }

    public function updateSource(Request $request, LogSource $source): JsonResponse
    {
        $source->update($this->source($request, $source));

        return $this->ok(null, 'আপডেট হয়েছে');
    }

    public function destroySource(LogSource $source): JsonResponse
    {
        if ($source->router_id || $source->network_device_id) {
            return $this->fail('এটা রাউটার বা ডিভাইসের তালিকা থেকে এসেছে। দরকার না হলে বন্ধ করে রাখুন।', 409);
        }
        if ($source->nat_count + $source->syslog_count > 0) {
            return $this->fail('এর লগ জমা আছে, তাই মোছা যায় না। বন্ধ করে রাখুন।', 409);
        }
        $source->delete();

        return $this->ok(null, 'মুছে ফেলা হয়েছে');
    }

    /** রাউটারে লগ পাঠানোর সেটিং বসানো (queue তে) */
    public function configure(LogSource $source): JsonResponse
    {
        if (! $source->router?->controls()) {
            return $this->fail('রাউটার "শুধু দেখা" মোডে আছে। স্ক্রিপ্ট হাতে চালান, অথবা রাউটারে নিয়ন্ত্রণ চালু করুন।', 409);
        }
        if (! SourceService::server()) {
            return $this->fail('আগে সেটিংসে এই সার্ভারের IP দিন', 409);
        }
        $source->forceFill(['config_status' => 'pending', 'config_error' => null])->saveQuietly();
        ConfigureLogSource::dispatch($source->id);

        return $this->ok(null, 'রাউটারে পাঠানো হচ্ছে, এক মিনিটের মধ্যে হয়ে যাবে');
    }

    public function syslog(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after:from'], 'log_source_id' => ['nullable', 'integer'], 'search' => ['nullable', 'string', 'max:100'], 'severity' => ['nullable', 'integer', 'between:0,7']]);
        $names = LogSource::pluck('name', 'id');
        try {
            $rows = $this->store->syslog(array_filter($data, fn ($v, $k) => $v !== null && ! in_array($k, ['from', 'to'], true), ARRAY_FILTER_USE_BOTH), Carbon::parse($data['from']), Carbon::parse($data['to']), 500);
        } catch (Throwable $e) {
            return $this->fail('লগের ডাটাবেস সাড়া দিচ্ছে না: '.mb_substr($e->getMessage(), 0, 200), 503);
        }

        return $this->ok(array_map(fn ($r) => ['logged_at' => $r['logged_at'], 'severity' => (int) $r['severity'], 'topics' => $r['topics'], 'message' => $r['message'], 'source' => $names[$r['log_source_id']] ?? null], $rows), '', ['limited' => count($rows) >= 500]);
    }

    public function archives(Request $request): JsonResponse
    {
        $page = LogArchive::orderByDesc('date')->orderBy('type')->when($request->input('filter.type'), fn ($q, $t) => $q->where('type', $t))->paginate($this->perPage($request));
        $page->through(fn (LogArchive $a) => $a->only(['id', 'type', 'file', 'size_bytes', 'row_count', 'sha256', 'chain_hash', 'problem']) + ['date' => $a->date->toDateString(),
            'copied_at' => $a->copied_at?->toIso8601String(), 'verified_at' => $a->verified_at?->toIso8601String(), 'deleted_at' => $a->deleted_at?->toIso8601String()]);

        return $this->paged($page);
    }

    public function storage(): JsonResponse
    {
        return $this->ok(['storage' => $this->monitor->storage(), 'status' => $this->monitor->status()]);
    }

    public function verify(ArchiveService $archives): JsonResponse
    {
        set_time_limit(300);
        $result = $archives->verify();
        AuditLogger::log('btrc_archive_verified', null, [], ['checked' => $result['checked'], 'problems' => count($result['problems'])]);

        return $this->ok($result, $result['problems'] ? count($result['problems']).' টা সমস্যা পাওয়া গেছে' : "{$result['checked']} টা ফাইল মিলেছে, কোনোটা বদলায়নি");
    }

    public function downloadArchive(LogArchive $archive): BinaryFileResponse|JsonResponse
    {
        if ($archive->deleted_at || ! is_file($archive->path())) {
            return $this->fail('ফাইলটা আর নেই', 404);
        }
        AuditLogger::log('btrc_archive_downloaded', $archive, [], ['date' => $archive->date->toDateString(), 'type' => $archive->type]);

        return response()->download($archive->path(), basename($archive->file), ['Content-Type' => 'application/gzip', 'Cache-Control' => 'no-store']);
    }

    /** মাসের লগের হিসাব: কোন দিন কত লগ, ফাইলের চিহ্ন, কখন বন্ধ ছিল */
    public function month(Request $request): JsonResponse|BinaryFileResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'export' => ['nullable', 'boolean']]);
        $from = Carbon::createFromFormat('!Y-m', $data['month']);
        $to = $from->copy()->endOfMonth();
        $archives = LogArchive::whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->orderBy('date')->get()->groupBy(fn ($a) => $a->date->toDateString());
        $days = $archives->map(fn ($rows, $date) => ['date' => $date, 'complete' => $rows->count() === count(LogArchive::TYPES)] + $rows->mapWithKeys(fn ($a) => [$a->type => ['rows' => $a->row_count, 'bytes' => $a->size_bytes, 'sha256' => $a->sha256]])->all())->values();
        $gaps = Alert::where('type', 'btrc_log')->where('opened_at', '<=', $to)->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>=', $from))->orderBy('opened_at')->get()
            ->map(fn (Alert $a) => ['message' => $a->message, 'from' => $a->opened_at->toIso8601String(), 'to' => $a->resolved_at?->toIso8601String(), 'minutes' => (int) $a->opened_at->diffInMinutes($a->resolved_at ?? now())]);
        $summary = ['customers' => Customer::withoutGlobalScopes()->whereNull('deleted_at')->where('status', 'active')->count(), 'sources' => LogSource::where('is_active', true)->count(),
            'lookups' => LogLookup::whereBetween('created_at', [$from, $to])->count()] + collect(LogArchive::TYPES)->mapWithKeys(fn ($t) => [$t => (int) $days->sum(fn ($d) => $d[$t]['rows'] ?? 0)])->all();

        if ($data['export'] ?? false) {
            return Xlsx::download("btrc-{$data['month']}.xlsx", ['তারিখ', 'সেশন', 'NAT', 'Syslog', 'SHA-256 (সেশন)', 'SHA-256 (NAT)', 'SHA-256 (Syslog)'],
                [...$days->map(fn ($d) => [$d['date'], $d['session']['rows'] ?? 0, $d['nat']['rows'] ?? 0, $d['syslog']['rows'] ?? 0, $d['session']['sha256'] ?? '', $d['nat']['sha256'] ?? '', $d['syslog']['sha256'] ?? '']),
                    [], ['লগ বন্ধ বা সমস্যা', 'শুরু', 'শেষ', 'মিনিট'], ...$gaps->map(fn ($g) => [$g['message'], $g['from'], $g['to'] ?? 'চলছে', $g['minutes']])],
                [['BTRC লগের মাসিক রিপোর্ট', $data['month']], ['চালু গ্রাহক', $summary['customers']], ['লগ পাঠায় এমন ডিভাইস', $summary['sources']], ['লগ খোঁজা হয়েছে', $summary['lookups']], []]);
        }

        return $this->ok(['days' => $days, 'gaps' => $gaps, 'summary' => $summary]);
    }

    public function settings(): JsonResponse
    {
        return $this->ok(BtrcSettings::all() + ['has_password' => BtrcSettings::clickhousePassword() !== '', 'default_path' => storage_path('app/btrc'), 'server' => SourceService::server()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'collector' => ['required', 'boolean'], 'syslog_port' => ['required', 'integer', 'between:1,65535'], 'flow_port' => ['required', 'integer', 'between:1,65535', 'different:syslog_port'],
            'server_address' => ['nullable', 'ipv4'], 'store' => ['required', 'in:database,clickhouse'],
            'clickhouse_url' => ['required_if:store,clickhouse', 'nullable', 'url:http,https', 'max:200'], 'clickhouse_database' => ['required_if:store,clickhouse', 'nullable', 'regex:/^[A-Za-z0-9_]{1,60}$/'], 'clickhouse_user' => ['nullable', 'string', 'max:60'], 'clickhouse_password' => ['nullable', 'string', 'max:200'],
            'hot_days' => ['required', 'integer', 'between:7,1000'], 'archive_days' => ['required', 'integer', 'between:30,3650', 'gte:hot_days'], 'archive_path' => ['nullable', 'string', 'max:200'], 'copy_path' => ['nullable', 'string', 'max:200'],
            'stale_minutes' => ['required', 'integer', 'between:5,1440'], 'unlock_minutes' => ['required', 'integer', 'between:5,120'],
        ], ['archive_days.gte' => 'আর্কাইভ ফাইল ডাটাবেসের চেয়ে কম দিন রাখা যায় না', 'flow_port.different' => 'দুটো পোর্ট আলাদা হতে হবে']);
        foreach (['archive_path', 'copy_path'] as $path) {
            if (! empty($data[$path]) && (! is_dir($data[$path]) || ! is_writable($data[$path]))) {
                throw ValidationException::withMessages([$path => 'ফোল্ডারটা নেই বা লেখা যায় না']);
            }
        }
        $old = BtrcSettings::all();
        if (($data['archive_path'] ?? null) !== $old['archive_path'] && LogArchive::whereNull('deleted_at')->exists()) {
            throw ValidationException::withMessages(['archive_path' => 'আর্কাইভ তৈরি হয়ে গেছে। জায়গা বদলাতে আগে ফাইলগুলো নতুন জায়গায় সরাতে হবে।']);
        }
        if (! empty($data['clickhouse_password'])) {
            Setting::put(BtrcSettings::GROUP, 'clickhouse_password', $data['clickhouse_password'], true);
        }
        unset($data['clickhouse_password']);
        if ($data['store'] === 'clickhouse') {
            foreach (['clickhouse_url', 'clickhouse_database', 'clickhouse_user'] as $key) {
                Setting::put(BtrcSettings::GROUP, $key, $data[$key] ?? BtrcSettings::DEFAULTS[$key]);
            }
            try {
                app(ClickHouseStore::class)->install();
            } catch (Throwable $e) {
                throw ValidationException::withMessages(['clickhouse_url' => 'ClickHouse এ সংযোগ হয়নি: '.mb_substr($e->getMessage(), 0, 150)]);
            }
        }
        if ($data['collector'] && ! $old['started_on']) {
            $data['started_on'] = today()->toDateString();
        }
        foreach ($data as $key => $value) {
            Setting::put(BtrcSettings::GROUP, $key, $value);
        }
        Cache::put(Collector::RESTART, time(), now()->addDay()); // নতুন পোর্ট বা জায়গা ধরতে collector নিজে আবার চালু হবে
        AuditLogger::log('btrc_settings_updated', null, array_intersect_key($old, $data), $data);

        return $this->settings();
    }

    private function source(Request $request, ?LogSource $source = null): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:100'], 'ip' => ['required', 'ipv4', Rule::unique('log_sources')->ignore($source)], 'is_active' => ['boolean'], 'expects_nat' => ['boolean']],
            ['ip.unique' => 'এই IP আগেই আছে', 'ip.ipv4' => 'সঠিক IPv4 ঠিকানা দিন']);
    }
}
