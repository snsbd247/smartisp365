<?php

namespace App\Modules\Network\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Services\MoneyRouter;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\Rules;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\HotspotVoucherBatch;
use App\Modules\Network\Models\HotspotVoucherSale;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterSync;
use App\Modules\Network\Services\VoucherService;
use App\Modules\Network\Support\NetworkSettings;
use App\Modules\Package\Models\Package;
use App\Modules\Payment\Services\GatewaySettings;
use App\Modules\Payment\Services\OnlinePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Studio → নেটওয়ার্ক → Hotspot ভাউচার, আর ওয়েবসাইটে ভাউচার কেনা */
class VoucherController extends Controller
{
    use ApiResponse;

    public function __construct(private VoucherService $vouchers) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter.status' => ['nullable', Rule::in(HotspotVoucher::STATUSES)], 'filter.batch_id' => ['nullable', 'integer'], 'filter.router_id' => ['nullable', 'integer'],
            'filter.package_id' => ['nullable', 'integer'], 'filter.search' => ['nullable', 'string', 'max:50'], 'filter.online' => ['nullable', 'boolean'],
        ])['filter'] ?? [];
        $page = HotspotVoucher::with(['package:id,name,validity,validity_unit', 'router:id,name', 'sale:id,sale_no,buyer_name,buyer_mobile,date,method'])->whereIn('router_id', Router::withTrashed()->select('id'))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['batch_id'] ?? null, fn ($q, $v) => $q->where('batch_id', $v))
            ->when($f['router_id'] ?? null, fn ($q, $v) => $q->where('router_id', $v))
            ->when($f['package_id'] ?? null, fn ($q, $v) => $q->where('package_id', $v))
            ->when($f['online'] ?? null, fn ($q) => $q->whereNull('batch_id'))
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where(fn ($w) => $w->where('code', 'like', "%{$v}%")->orWhereHas('sale', fn ($s) => $s->where('buyer_mobile', 'like', "%{$v}%")->orWhere('sale_no', $v))))
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (HotspotVoucher $v) => $v->only(['id', 'code', 'price', 'status', 'mac_address', 'sync_status', 'sync_error', 'batch_id']) + [
            'package' => $v->package->only(['id', 'name', 'validity', 'validity_unit']), 'router' => $v->router?->name, 'sale' => $v->sale?->only(['id', 'sale_no', 'buyer_name', 'buyer_mobile', 'method']),
            'sold_at' => $v->sale?->date->toDateString(), 'activated_at' => $v->activated_at?->toIso8601String(), 'expires_at' => $v->expires_at?->toIso8601String(), 'created_at' => $v->created_at->toIso8601String(),
        ]), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function batches(Request $request): JsonResponse
    {
        $page = HotspotVoucherBatch::with(['package:id,name,validity,validity_unit', 'router:id,name', 'creator:id,name'])->whereIn('router_id', Router::withTrashed()->select('id'))
            ->withCount(collect(HotspotVoucher::STATUSES)->mapWithKeys(fn ($s) => ["vouchers as {$s}_count" => fn ($q) => $q->where('status', $s)])->all())
            ->withCount(['vouchers as unsynced_count' => fn ($q) => $q->whereIn('sync_status', ['pending', 'failed', 'skipped'])])
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (HotspotVoucherBatch $b) => $b->only(['id', 'quantity', 'prefix', 'price', 'note', 'unsynced_count']) + [
            'package' => $b->package->only(['id', 'name', 'validity', 'validity_unit']), 'router' => $b->router?->name, 'creator' => $b->creator?->name, 'created_at' => $b->created_at->toIso8601String(),
            'counts' => collect(HotspotVoucher::STATUSES)->mapWithKeys(fn ($s) => [$s => $b->{"{$s}_count"}]),
        ]), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function sales(Request $request): JsonResponse
    {
        $page = HotspotVoucherSale::with(['creator:id,name', 'customer:id,code', 'vouchers.package:id,name'])->when($request->user()->branch_id, fn ($q, $b) => $q->where('branch_id', $b))->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (HotspotVoucherSale $s) => $s->only(['id', 'sale_no', 'quantity', 'amount', 'method', 'buyer_name', 'buyer_mobile', 'note']) + [
            'date' => $s->date->toDateString(), 'creator' => $s->creator?->name, 'online' => $s->gateway_transaction_id !== null, 'package' => $s->vouchers->first()?->package->name,
            'customer' => $s->customer?->only(['id', 'code']),
        ]), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    /** ভাউচার বানানো যায় এমন প্যাকেজ */
    public function options(): JsonResponse
    {
        return $this->ok([
            'packages' => self::packages(),
            'routers' => Router::where('is_active', true)->orderBy('name')->get(['id', 'name', 'mode']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'package_id' => ['required', 'integer'], 'router_id' => ['required', 'integer'], 'quantity' => ['required', 'integer', 'between:1,1000'],
            'prefix' => ['nullable', 'string', 'max:6', 'regex:/^[A-Za-z0-9]+$/'], 'note' => ['nullable', 'string', 'max:300'],
        ], ['prefix.regex' => 'শুধু ইংরেজি অক্ষর ও সংখ্যা']);
        if (! Router::where('is_active', true)->whereKey($data['router_id'])->exists()) {
            return $this->fail('চালু রাউটার বাছুন', 422, ['router_id' => ['চালু রাউটার বাছুন']]);
        }
        $batch = $this->vouchers->generate($data, $request->user()->id);

        return $this->ok(['id' => $batch->id], "{$batch->quantity} টা ভাউচার তৈরি হয়েছে", [], 201);
    }

    /** কার্ড ছাপানোর জন্য এক ব্যাচের কোড (বাতিল ও শেষ হওয়া বাদে) */
    public function print(HotspotVoucherBatch $batch): JsonResponse
    {
        abort_unless(Router::withTrashed()->whereKey($batch->router_id)->exists(), 404);
        $batch->load('package');
        AuditLogger::log('vouchers_printed', $batch);

        return $this->ok(['package' => $batch->package->only(['name', 'validity', 'validity_unit', 'download_kbps', 'data_limit_mb']), 'price' => $batch->price,
            'codes' => $batch->vouchers()->whereIn('status', ['unused', 'sold'])->orderBy('id')->pluck('code')]);
    }

    public function sell(Request $request): JsonResponse
    {
        $data = $request->validate([
            'batch_id' => ['required_without:ids', 'integer'], 'quantity' => ['required_with:batch_id', 'integer', 'min:1', 'max:1000'],
            'ids' => ['required_without:batch_id', 'array', 'min:1', 'max:1000'], 'ids.*' => ['integer'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'method' => ['required', 'in:cash,bkash,nagad,bank'], 'money_account_id' => ['nullable', 'integer'],
            'buyer_name' => ['nullable', 'string', 'max:100'], 'buyer_mobile' => ['nullable', 'string', 'max:20'], 'note' => ['nullable', 'string', 'max:300'],
        ]);
        $data['money_account_id'] = MoneyRouter::check($data['money_account_id'] ?? null, $request->user())?->id;
        $sale = $this->vouchers->sell($data, $request->user()->id);

        return $this->ok(['id' => $sale->id], "বিক্রি {$sale->sale_no} সংরক্ষণ হয়েছে", [], 201);
    }

    /** বাতিল: রাউটার থেকেও সরে যায় */
    public function disable(HotspotVoucher $voucher): JsonResponse
    {
        abort_unless(Router::withTrashed()->whereKey($voucher->router_id)->exists(), 404);
        if (! in_array($voucher->status, HotspotVoucher::USABLE, true)) {
            return $this->fail('ভাউচারটি আগেই শেষ বা বাতিল', 409);
        }
        $old = $voucher->status;
        $voucher->update(['status' => 'disabled', 'sync_status' => 'pending']);
        RouterSync::dispatch($voucher->router_id);
        AuditLogger::log('voucher_disabled', $voucher->batch, ['code' => $voucher->code, 'status' => $old], ['status' => 'disabled']);

        return $this->ok(null, 'ভাউচার বাতিল হয়েছে');
    }

    // ── ওয়েবসাইট (লগিন ছাড়া) ─────────────────────────────

    public function shop(Request $request): JsonResponse
    {
        $on = NetworkSettings::get('voucher_online') && GatewaySettings::available() !== [] && $this->shopRouter($request);

        return $this->ok(['enabled' => (bool) $on, 'gateways' => $on ? GatewaySettings::available() : [], 'packages' => $on ? self::packages(true) : []]);
    }

    public function buy(Request $request, OnlinePaymentService $payments): JsonResponse
    {
        $request->merge(['mobile' => Rules::mobile($request->input('mobile'))]);
        $data = $request->validate([
            'package_id' => ['required', 'integer'], 'name' => ['required', 'string', 'max:150'], 'mobile' => ['required', Rules::MOBILE], 'gateway' => ['required', 'string', 'max:20'], 'base' => ['nullable', 'string', 'max:255'], 'login' => ['nullable', 'string', 'max:200'],
        ], ['name.required' => 'আপনার নাম দিন', 'mobile.required' => 'মোবাইল নম্বর দিন', 'mobile.regex' => 'সঠিক মোবাইল নম্বর দিন', 'gateway.required' => 'কীভাবে দেবেন বাছুন']);
        $router = $this->shopRouter($request);
        if (! NetworkSettings::get('voucher_online') || ! $router) {
            return $this->fail('অনলাইনে ভাউচার বিক্রি এখন বন্ধ', 409);
        }
        $package = VoucherService::package($data['package_id']);
        abort_unless($package->is_public && $package->price > 0, 404);
        [$trx, $url] = $payments->startVoucher(['package_id' => $package->id, 'package' => $package->name, 'router_id' => $router->id, 'name' => trim($data['name']), 'mobile' => $data['mobile'], 'login' => self::loginUrl($data['login'] ?? null)],
            $package->price, $data['gateway'], OnlinePaymentService::safeBase($data['base'] ?? null, $request), $request->ip());

        return $this->ok(['url' => $url, 'ref' => $trx->ref]);
    }

    /** Studio: কাস্টমারের কেনা কোড */
    public function ofCustomer(Request $request, Customer $customer): JsonResponse
    {
        return $this->bought($request, $customer->id);
    }

    /** পোর্টাল → আমার WiFi কোড */
    public function mine(Request $request): JsonResponse
    {
        return $this->bought($request, $request->user()->id);
    }

    private function bought(Request $request, int $customerId): JsonResponse
    {
        $page = HotspotVoucher::with(['package', 'sale:id,date'])->whereRelation('sale', 'customer_id', $customerId)->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (HotspotVoucher $v) => [
            'id' => $v->id, 'code' => $v->code, 'price' => $v->price, 'router_id' => $v->router_id, 'package' => $v->package?->name,
            'validity' => $v->package?->validity, 'validity_unit' => $v->package?->validity_unit,
            'status' => $v->status === 'active' && $v->expires_at?->isPast() ? 'expired' : $v->status, 'bought_at' => $v->created_at?->toIso8601String(),
            'activated_at' => $v->activated_at?->toIso8601String(), 'expires_at' => $v->expires_at?->toIso8601String(),
        ]), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    /** লগিন পেজের লিংকে রাউটার থাকে (?router=), না হলে সেটিংসের টা */
    private function shopRouter(Request $request): ?Router
    {
        $routers = Router::withoutGlobalScope('branch')->where('is_active', true)->where('mode', 'control'); // শুধু দেখা মোডে কোড রাউটারে যায় না

        return ($request->integer('router') ? (clone $routers)->find($request->integer('router')) : null) ?? $routers->find(NetworkSettings::get('voucher_router_id'));
    }

    /** রাউটারের লগিন পেজ (কেনার পর এক চাপে ঢোকার জন্য); শুধু ভেতরের IP, যাতে লিংক বদলে কোড অন্য কোথাও নেওয়া না যায় */
    private static function loginUrl(?string $url): ?string
    {
        if (! preg_match('#^http://((?:\d{1,3}\.){3}\d{1,3})(:\d{1,5})?/login$#', (string) $url, $m)) {
            return null;
        }

        return filter_var($m[1], FILTER_VALIDATE_IP) && ! filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) ? $url : null;
    }

    private static function packages(bool $public = false)
    {
        return Package::where('connection_type', 'hotspot')->where('validity_unit', '!=', 'month')->where('status', 'active')
            ->when($public, fn ($q) => $q->where('is_public', true)->where('price', '>', 0))->orderBy('price')
            ->get(['id', 'name', 'price', 'validity', 'validity_unit', 'download_kbps', 'data_limit_mb']);
    }
}
