<?php

namespace App\Modules\Btrc\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Btrc\Http\Middleware\EnsureLogAccess;
use App\Modules\Btrc\Models\LogLookup;
use App\Modules\Btrc\Services\LookupService;
use App\Modules\Btrc\Support\BtrcSettings;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Xlsx;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Studio → BTRC লগ → IP খোঁজা ও কাস্টমারের লগ। প্রতিটা খোঁজা log_lookups এ থাকে। */
class LookupController extends Controller
{
    use ApiResponse;

    public function __construct(private LookupService $lookup) {}

    public function unlock(Request $request, Google2FA $google2fa): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']], ['code.*' => '৬ সংখ্যার কোড দিন']);
        $user = $request->user();
        if (! $user->two_factor_enabled) {
            return $this->fail('আগে প্রোফাইল থেকে 2FA চালু করুন', 409);
        }
        if (! $google2fa->verifyKey($user->two_factor_secret, $data['code'], 1)) {
            AuditLogger::log('btrc_unlock_failed', $user);

            return $this->fail('কোডটি সঠিক নয়', 422, ['code' => ['কোডটি সঠিক নয়']]);
        }
        Cache::put(EnsureLogAccess::key($request), true, now()->addMinutes((int) BtrcSettings::get('unlock_minutes')));
        AuditLogger::log('btrc_unlocked', $user);

        return $this->ok(['minutes' => (int) BtrcSettings::get('unlock_minutes')], 'লগ খোঁজা যাবে');
    }

    public function ip(Request $request): JsonResponse
    {
        $data = $request->validate($this->common() + [
            'ip' => ['required', 'ipv4'], 'port' => ['nullable', 'integer', 'between:1,65535'], 'time' => ['required', 'date', 'before_or_equal:now'],
            'window' => ['nullable', 'integer', 'between:0,3600'], 'proto' => ['nullable', 'in:1,6,17'], 'dst_ip' => ['nullable', 'ipv4'],
        ], ['time.before_or_equal' => 'ভবিষ্যতের সময় দেওয়া যাবে না', 'ip.ipv4' => 'সঠিক IPv4 ঠিকানা দিন']);
        $result = $this->lookup->byIp($data, $request->user()->can('kyc.view'));
        $owners = collect($result['matches'])->pluck('customer.id')->filter()->unique();

        return $this->save($request, 'ip', $data, $result, $owners->count() === 1 ? $owners->first() : null, count($result['matches']));
    }

    public function customer(Request $request): JsonResponse
    {
        $data = $request->validate($this->common() + ['customer_id' => ['required', 'integer', 'exists:customers,id'], 'from' => ['required', 'date'], 'to' => ['required', 'date', 'after:from'], 'nat' => ['boolean']]);
        [$from, $to] = [Carbon::parse($data['from']), Carbon::parse($data['to'])];
        if ($from->diffInDays($to) > (($data['nat'] ?? false) ? 7 : 366)) {
            return $this->fail(($data['nat'] ?? false) ? 'ওয়েবসাইটের লগসহ একবারে ৭ দিনের বেশি দেখা যায় না' : 'একবারে এক বছরের বেশি দেখা যায় না');
        }
        $customer = Customer::withoutGlobalScopes()->with(['zone:id,name', 'area:id,name'])->findOrFail($data['customer_id']);
        $result = $this->lookup->byCustomer($customer, $from, $to, (bool) ($data['nat'] ?? false), $request->user()->can('kyc.view'));

        return $this->save($request, 'customer', $data, $result, $customer->id, count($result['sessions']));
    }

    /** কে কী খুঁজেছে */
    public function index(Request $request): JsonResponse
    {
        $page = LogLookup::with(['user:id,name', 'customer:id,code,name'])
            ->when($request->input('filter.q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('reference_no', 'like', "%{$s}%")->orWhere('reason', 'like', "%{$s}%")))
            ->when($request->input('filter.user_id'), fn ($q, $id) => $q->where('user_id', $id))
            ->orderByDesc('id')->select(['id', 'user_id', 'customer_id', 'kind', 'params', 'reference_no', 'reason', 'matches', 'created_at'])->paginate($this->perPage($request));
        $page->through(fn (LogLookup $l) => $this->row($l));

        return $this->paged($page);
    }

    public function show(LogLookup $lookup): JsonResponse
    {
        return $this->ok($this->row($lookup) + ['result' => $lookup->result]);
    }

    public function export(LogLookup $lookup): BinaryFileResponse
    {
        AuditLogger::log('btrc_lookup_exported', $lookup);
        $r = $lookup->result;
        $p = $lookup->params;
        $before = [['রেফারেন্স', $lookup->reference_no], ['কারণ', $lookup->reason], ['খোঁজা হয়েছে', $lookup->created_at->format('d-m-Y H:i:s').' — '.($lookup->user?->name ?? '')],
            $lookup->kind === 'ip' ? ['Public IP', $p['ip'].(isset($p['port']) ? ":{$p['port']}" : ''), $p['time'], '± '.($p['window'] ?? 60).' সেকেন্ড'] : ['সময়', $p['from'], $p['to']], []];
        $people = $lookup->kind === 'ip' ? $r['matches'] : array_map(fn ($s) => $s + ['customer' => $r['customer']], $r['sessions']);
        $rows = array_map(fn ($m) => [$m['customer']['code'] ?? '', $m['customer']['name'] ?? ($m['voucher'] ?? ''), $m['customer']['mobile'] ?? '', $m['customer']['nid'] ?? '', $m['customer']['address'] ?? '', $m['username'], $m['ip'], $m['mac'], $m['router'], $m['started_at'], $m['ended_at'] ?? 'চলছে'], $people);
        if ($r['nat']) {
            $rows[] = [];
            $rows[] = ['NAT শুরু', 'শেষ', 'প্রোটোকল', 'প্রাইভেট IP', 'পোর্ট', 'Public IP', 'পোর্ট', 'গন্তব্য', 'পোর্ট', 'রাউটার'];
            foreach ($r['nat'] as $n) {
                $rows[] = [$n['started_at'], $n['ended_at'] ?? '', $n['proto'] ?? '', $n['src_ip'], $n['src_port'] ?? '', $n['nat_ip'], $n['nat_port'] ?? "{$n['port_from']}-{$n['port_to']}", $n['dst_ip'] ?? '', $n['dst_port'] ?? '', $n['source']];
            }
        }

        return Xlsx::download("btrc-lookup-{$lookup->id}.xlsx", ['কাস্টমার আইডি', 'নাম', 'মোবাইল', 'NID', 'ঠিকানা', 'ইউজারনেম', 'IP', 'MAC', 'রাউটার', 'শুরু', 'শেষ'], $rows, $before);
    }

    private function common(): array
    {
        return ['reference_no' => ['required', 'string', 'max:100'], 'reason' => ['required', 'string', 'max:500']];
    }

    private function save(Request $request, string $kind, array $data, array $result, ?int $customerId, int $matches): JsonResponse
    {
        $lookup = LogLookup::create(['user_id' => $request->user()->id, 'kind' => $kind, 'params' => array_diff_key($data, ['reference_no' => 1, 'reason' => 1]), 'reference_no' => $data['reference_no'],
            'reason' => $data['reason'], 'result' => $result, 'matches' => $matches, 'customer_id' => $customerId]);

        return $this->ok($this->row($lookup->load(['user:id,name', 'customer:id,code,name'])) + ['result' => $result]);
    }

    private function row(LogLookup $l): array
    {
        return $l->only(['id', 'kind', 'params', 'reference_no', 'reason', 'matches']) + ['created_at' => $l->created_at->toIso8601String(), 'user' => $l->user?->name, 'customer' => $l->customer?->only(['id', 'code', 'name'])];
    }
}
