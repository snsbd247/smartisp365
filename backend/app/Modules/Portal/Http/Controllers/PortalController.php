<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Http\Resources\InvoiceResource;
use App\Modules\Billing\Http\Resources\PaymentResource;
use App\Modules\Billing\Models\CustomerTransaction;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Services\ReferralService;
use App\Modules\Field\Models\ServiceRequest;
use App\Modules\Field\Services\OutageService;
use App\Modules\Network\Http\Controllers\SessionController;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\NetworkSession;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\LiveSpeed;
use App\Modules\Olt\Models\Onu;
use App\Modules\Olt\Support\OltSettings;
use App\Modules\Package\Services\UpgradeOffer;
use App\Modules\Package\Support\UpsellSettings;
use App\Modules\Payment\Services\GatewaySettings;
use App\Modules\Portal\Models\MediaServer;
use App\Modules\Portal\Models\PortalNotice;
use App\Modules\Support\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * কাস্টমার পোর্টাল (/account): হোম, বিল, রসিদ, লেজার। অনুরোধ PortalRequestController এ।
 * পোর্টালে BranchScope কাজ করে না (web ইউজার নেই), তাই প্রতিটা query তে customer_id বাধ্যতামূলক।
 */
class PortalController extends Controller
{
    use ApiResponse;

    public function home(Request $request): JsonResponse
    {
        $customer = $this->me($request)->load(['services.package', 'area']);
        $company = Setting::group('company');
        $notices = PortalNotice::live()->for('portal')
            ->at($customer->branch_id, $customer->zone_id, $customer->area_id, $customer->area?->parent_id)
            ->latest('id')->limit(30)->get();

        return $this->ok([
            'customer' => $customer->only(['id', 'code', 'name', 'mobile', 'status']) + ['mobile_verified' => $customer->mobile_verified_at !== null],
            'balance' => round((float) $customer->balance, 2),
            'services' => $customer->services->map(fn (CustomerService $s) => $this->service($s))->values(),
            'open_invoices' => Invoice::where('customer_id', $customer->id)->whereIn('status', Invoice::OPEN)->count(),
            'open_tickets' => Ticket::where('customer_id', $customer->id)->whereIn('status', Ticket::ACTIVE)->count(),
            'open_requests' => ServiceRequest::where('customer_id', $customer->id)->whereIn('status', ServiceRequest::ACTIVE)->count(),
            'wifi_codes' => HotspotVoucher::whereRelation('sale', 'customer_id', $customer->id)->count(),
            'marquee' => $notices->where('type', 'marquee')->map(fn ($n) => $n->title)->values(),
            'notices' => $notices->where('type', 'notice')->map(fn ($n) => [
                'id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'at' => ($n->starts_at ?? $n->created_at)?->toIso8601String(),
            ])->values(),
            'outages' => OutageService::forCustomer($customer->id),
            'media' => MediaServer::where('is_active', true)->orderBy('sort')->orderBy('id')->get(['id', 'name', 'url', 'type', 'note']),
            'company' => ['name' => $company['name'] ?? config('app.name'), 'hotline' => $company['hotline'] ?? null, 'phone' => $company['phone'] ?? null],
            'offers' => UpgradeOffer::forCustomer($customer),
            'offer_note' => UpsellSettings::get('note') ?: null,
            'online_payment' => GatewaySettings::available() !== [], // চালু কোনো গেটওয়ে থাকলে "এখনই পরিশোধ করুন"
        ]);
    }

    /** এই মুহূর্তের গতি (bps)। অ্যাপ বারবার ডাকে, তাই রাউটার না পেলেও error নয়, up/down null। */
    public function live(Request $request, int $id): JsonResponse
    {
        $service = $this->me($request)->services()->findOrFail($id);
        $live = app(LiveSpeed::class)->for($service);

        return $this->ok([
            'at' => now()->toIso8601String(),
            'online' => (bool) $service->is_online,
            'up' => $live['up'] ?? null,
            'down' => $live['down'] ?? null,
            'unavailable' => $live === null ? $this->liveReason($service) : null,
            'onu' => $this->onuSignal($service->id),
        ]);
    }

    /** কানেকশনের বিস্তারিত: IP, MAC, রাউটার, এলাকা, আপটাইম, প্যাকেজের সীমা */
    public function connection(Request $request, int $id): JsonResponse
    {
        $customer = $this->me($request);
        $service = $customer->services()->with('package')->findOrFail($id);
        $session = $this->openSession($service->id);

        return $this->ok($this->service($service) + [
            'ip' => $session?->ip ?: $service->ip_address,
            'mac' => $session?->mac ?: $service->mac_address,
            'router' => $service->router_id ? Router::withoutGlobalScopes()->find($service->router_id)?->name : null,
            'area' => $customer->area?->name,
            'session_started_at' => $session?->started_at?->toIso8601String(),
            'uptime_seconds' => $session?->started_at ? $session->started_at->diffInSeconds(now()) : null,
            'onu' => $this->onuSignal($service->id),
            'unavailable' => $service->router_id ? null : 'no_router',
        ]);
    }

    /** গ্রাহকের ONU এর বিস্তারিত ও শেষ ৭ দিনের সিগন্যাল */
    public function device(Request $request, int $id): JsonResponse
    {
        $service = $this->me($request)->services()->findOrFail($id);
        $onu = Onu::forService($service->id)->with('device')->first();
        if (! $onu) {
            return $this->ok(['onu' => null, 'unavailable' => 'no_onu', 'signals' => []]);
        }

        $signals = $onu->signals()->where('at', '>=', now()->subDays(7))->orderBy('at')
            ->get(['at', 'status', 'rx_power', 'olt_rx_power'])
            ->map(fn ($s) => ['at' => $s->at?->toIso8601String(), 'status' => $s->status, 'rx_power' => $s->rx_power, 'olt_rx_power' => $s->olt_rx_power]);

        return $this->ok([
            'onu' => $onu->summary() + ['level_label' => OltSettings::levelLabel($onu->rx_power), 'olt' => $onu->device?->name],
            'signals' => $signals,
            'unavailable' => $signals->isEmpty() ? 'no_signal_history' : null,
        ]);
    }

    /** লগিন হিস্ট্রি: কবে উঠল, কবে নামল, কতক্ষণ, কত ডাটা */
    public function sessions(Request $request, int $id): JsonResponse
    {
        $service = $this->me($request)->services()->findOrFail($id);
        $page = NetworkSession::where('customer_service_id', $service->id)->latest('started_at')->latest('id')
            ->paginate($this->perPage($request));

        return $this->ok(collect($page->items())->map(fn (NetworkSession $s) => [
            'id' => $s->id, 'ip' => $s->ip, 'mac' => $s->mac,
            'started_at' => $s->started_at?->toIso8601String(),
            'ended_at' => $s->ended_at?->toIso8601String(),
            'online' => $s->ended_at === null,
            'seconds' => $s->started_at ? $s->started_at->diffInSeconds($s->ended_at ?? now()) : null,
            'bytes_up' => (int) $s->bytes_up, 'bytes_down' => (int) $s->bytes_down,
        ]), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
            'unavailable' => $service->router_id ? null : 'no_router']);
    }

    /** এখনো চালু সেশন (ended_at null) */
    private function openSession(int $serviceId): ?NetworkSession
    {
        return NetworkSession::where('customer_service_id', $serviceId)->whereNull('ended_at')
            ->latest('last_seen_at')->latest('id')->first();
    }

    /** ONU এর এখনকার লেজার/সিগন্যাল; ONU না থাকলে null */
    private function onuSignal(int $serviceId): ?array
    {
        $onu = Onu::forService($serviceId)->first();

        return $onu ? [
            'status' => $onu->status, 'rx_power' => $onu->rx_power, 'olt_rx_power' => $onu->olt_rx_power, 'tx_power' => $onu->tx_power,
            'level' => OltSettings::level($onu->rx_power), 'level_label' => OltSettings::levelLabel($onu->rx_power),
            'signal_at' => $onu->signal_at?->toIso8601String(),
        ] : null;
    }

    /** লাইভ গতি কেন পাওয়া গেল না, অ্যাপে কারণ দেখানোর জন্য */
    private function liveReason(CustomerService $service): string
    {
        return match (true) {
            ! $service->router_id => 'no_router',
            ! $service->is_online => 'offline',
            default => 'router_unreachable',
        };
    }

    /** নিজের রেফারেল কোড ও কতজন এসেছে (ফিচার: রেফারেল পুরস্কার) */
    public function referral(Request $request, ReferralService $referrals): JsonResponse
    {
        $summary = $referrals->summary($this->me($request));

        return $this->ok($summary['enabled'] ? $summary : ['enabled' => false]);
    }

    public function invoices(Request $request): JsonResponse
    {
        $page = Invoice::where('customer_id', $this->me($request)->id)->where('status', '!=', 'cancelled')
            ->latest('id')->paginate($this->perPage($request));

        return $this->paginated($page, InvoiceResource::class);
    }

    public function invoice(Request $request, int $id): JsonResponse
    {
        $invoice = Invoice::where('customer_id', $this->me($request)->id)->with(['customer', 'items', 'allocations.payment'])->findOrFail($id);

        return $this->ok(new InvoiceResource($invoice));
    }

    public function payments(Request $request): JsonResponse
    {
        $page = Payment::where('customer_id', $this->me($request)->id)->where('status', 'verified')
            ->latest('paid_at')->latest('id')->paginate($this->perPage($request));

        return $this->paginated($page, PaymentResource::class);
    }

    public function payment(Request $request, int $id): JsonResponse
    {
        $payment = Payment::where('customer_id', $this->me($request)->id)->where('status', 'verified')
            ->with(['customer', 'collector', 'allocations.invoice.items'])->findOrFail($id);

        return $this->ok(new PaymentResource($payment));
    }

    public function ledger(Request $request): JsonResponse
    {
        $page = CustomerTransaction::where('customer_id', $this->me($request)->id)->latest('id')->paginate($this->perPage($request));

        return $this->ok(collect($page->items())->map(fn ($t) => $t->only(['id', 'type', 'debit', 'credit', 'balance_after', 'note', 'created_at'])), '', [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ]);
    }

    private function service(CustomerService $s): array
    {
        return [
            'id' => $s->id, 'connection_type' => $s->connection_type, 'username' => $s->username, 'status' => $s->status,
            'suspend_reason' => $s->suspend_reason, 'monthly_fee' => $s->fee(),
            'expiry_at' => $s->expiry_at?->toIso8601String(), 'temp_extend_until' => $s->temp_extend_until?->toIso8601String(),
            'package' => $s->package ? $s->package->only(['id', 'name', 'download_kbps', 'upload_kbps', 'price']) : null,
            'is_online' => $s->router_id ? $s->is_online : null, // null = জানা যায় না
            'last_online_at' => $s->last_online_at?->toIso8601String(),
            'usage' => $s->router_id ? SessionController::daily($s->id, 30) : [],
        ];
    }

    private function me(Request $request): Customer
    {
        return Customer::withoutGlobalScopes()->findOrFail($request->user()->id);
    }
}
