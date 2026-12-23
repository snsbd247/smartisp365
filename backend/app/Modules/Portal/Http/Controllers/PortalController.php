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
use App\Modules\Field\Services\OutageService;
use App\Modules\Network\Http\Controllers\SessionController;
use App\Modules\Package\Models\Package;
use App\Modules\Payment\Services\GatewaySettings;
use App\Modules\Portal\Models\MediaServer;
use App\Modules\Portal\Models\PortalNotice;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketCategory;
use App\Modules\Support\Services\TicketService;
use App\Modules\Support\Services\TicketView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * কাস্টমার পোর্টাল (/account): হোম, বিল, রসিদ, লেজার, প্যাকেজ বদলের অনুরোধ।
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
            'marquee' => $notices->where('type', 'marquee')->map(fn ($n) => $n->title)->values(),
            'notices' => $notices->where('type', 'notice')->map(fn ($n) => [
                'id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'at' => ($n->starts_at ?? $n->created_at)?->toIso8601String(),
            ])->values(),
            'outages' => OutageService::forCustomer($customer->id),
            'media' => MediaServer::where('is_active', true)->orderBy('sort')->orderBy('id')->get(['id', 'name', 'url', 'type', 'note']),
            'company' => ['name' => $company['name'] ?? config('app.name'), 'hotline' => $company['hotline'] ?? null, 'phone' => $company['phone'] ?? null],
            'online_payment' => GatewaySettings::available() !== [], // চালু কোনো গেটওয়ে থাকলে "এখনই পরিশোধ করুন"
        ]);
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

    /** প্যাকেজ বদলের জন্য: একই কানেকশন টাইপের চালু প্যাকেজ */
    public function packages(Request $request): JsonResponse
    {
        $customer = $this->me($request)->load('services.package');
        $types = $customer->services->pluck('connection_type')->unique()->all();
        $open = Ticket::where('customer_id', $customer->id)->whereIn('status', Ticket::ACTIVE)
            ->whereHas('category', fn ($q) => $q->where('system_key', 'package_change'))->pluck('customer_service_id')->all();

        return $this->ok([
            'services' => $customer->services->whereIn('status', ['active', 'suspended'])->map(fn (CustomerService $s) => $this->service($s) + [
                'request_open' => in_array($s->id, $open, true),
            ])->values(),
            'packages' => Package::where('status', 'active')->whereIn('connection_type', $types ?: ['-'])->orderBy('price')
                ->get(['id', 'name', 'connection_type', 'download_kbps', 'upload_kbps', 'price', 'validity', 'validity_unit']),
        ]);
    }

    /** প্যাকেজ বদলের অনুরোধ → অফিসের টিকেট (ধরন "প্যাকেজ পরিবর্তন") */
    public function packageRequest(Request $request, TicketService $tickets): JsonResponse
    {
        $customer = $this->me($request);
        $data = $request->validate([
            'customer_service_id' => ['required', 'integer'],
            'package_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $service = CustomerService::with('package')->where('customer_id', $customer->id)->whereIn('status', ['active', 'suspended'])->find($data['customer_service_id']);
        $package = Package::where('status', 'active')->find($data['package_id']);
        if (! $service || ! $package || $package->connection_type !== $service->connection_type) {
            return $this->fail('এই প্যাকেজ এই কানেকশনে নেওয়া যায় না', 422, ['package_id' => ['এই প্যাকেজ এই কানেকশনে নেওয়া যায় না']]);
        }
        if ($package->id === $service->package_id) {
            return $this->fail('এটাই আপনার এখনকার প্যাকেজ', 422, ['package_id' => ['এটাই আপনার এখনকার প্যাকেজ']]);
        }
        $category = TicketCategory::where('system_key', 'package_change')->where('is_active', true)->first();
        $exists = Ticket::where('customer_service_id', $service->id)->whereIn('status', Ticket::ACTIVE)
            ->when($category, fn ($q) => $q->where('category_id', $category->id), fn ($q) => $q->where('subject', 'like', 'প্যাকেজ পরিবর্তন%'))->exists();
        if ($exists) {
            return $this->fail('এই কানেকশনের একটা অনুরোধ আগেই অপেক্ষায় আছে', 409);
        }
        $from = $service->package?->name ?? '—';
        $ticket = $tickets->create([
            'customer_id' => $customer->id, 'customer_service_id' => $service->id, 'category_id' => $category?->id, 'priority' => 'low',
            'subject' => "প্যাকেজ পরিবর্তন: {$from} → {$package->name}",
            'description' => trim("কাস্টমার পোর্টাল থেকে অনুরোধ: {$from} থেকে {$package->name} (৳{$package->price})।\n".($data['note'] ?? '')),
        ], 'portal', null);

        return $this->ok(['ticket' => TicketView::row($ticket->fresh())], 'অনুরোধ পাঠানো হয়েছে — অফিস যোগাযোগ করবে', [], 201);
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
