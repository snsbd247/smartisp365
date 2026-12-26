<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Http\Resources\InvoiceResource;
use App\Modules\Billing\Http\Resources\PaymentResource;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Billing\Support\PaymentRules;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerQuery;
use App\Modules\Olt\Http\Controllers\OnuController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * স্টাফ প্যানেল (/staff, মোবাইল): কাস্টমার খোঁজা, বিল নেওয়া, নিজের আজকের কালেকশন।
 * ডাটা নিজের ব্রাঞ্চে সীমাবদ্ধ (BranchScope)। টাকা নিতে পারে কালেক্টর ও ফিল্ড স্টাফ; টেকনিশিয়ান শুধু দেখে।
 */
class StaffController extends Controller
{
    use ApiResponse;

    public const COLLECT_ROLES = ['collector', 'field_staff'];

    /** মাঠে নেওয়া যায় এমন পেমেন্ট (ব্যাংক অফিসে) */
    private const METHODS = ['cash', 'bkash', 'nagad'];

    public function __construct(private BillingService $billing) {}

    public function customers(Request $request, CustomerQuery $query): JsonResponse
    {
        if (mb_strlen(trim((string) $request->input('filter.search'))) < 2) {
            return $this->ok([]);
        }
        $customers = $query->build($request)->with(['area.parent', 'services.package'])->limit(30)->get();

        return $this->ok($customers->map(fn (Customer $c) => $this->summary($c)));
    }

    public function customer(Request $request, Customer $customer): JsonResponse
    {
        $customer->load(['area.parent', 'zone', 'services.package']);
        $open = Invoice::where('customer_id', $customer->id)->whereIn('status', Invoice::OPEN)->orderBy('due_date')->orderBy('id')->get();
        $onus = OnuController::forServices($customer->services->modelKeys());
        $payments = Payment::where('customer_id', $customer->id)->where('status', 'verified')->latest('paid_at')->latest('id')->limit(5)->get();

        return $this->ok($this->summary($customer) + [
            'alt_mobile' => $customer->alt_mobile,
            'address' => $customer->address, 'lat' => $customer->lat, 'lng' => $customer->lng,
            'zone' => $customer->zone?->name,
            'services' => $customer->services->map(fn ($s) => [
                'id' => $s->id, 'package' => $s->package->name, 'username' => $s->username, 'status' => $s->status,
                'is_online' => $s->router_id ? $s->is_online : null, 'onu' => $onus[$s->id] ?? null,
                'suspend_reason' => $s->suspend_reason, 'fee' => round($s->fee() - $s->discount, 2),
                'expiry_at' => $s->expiry_at?->toIso8601String(),
                'temp_extend_until' => $s->temp_extend_until?->isFuture() ? $s->temp_extend_until->toIso8601String() : null,
            ]),
            'open_invoices' => InvoiceResource::collection($open)->resolve($request),
            'recent_payments' => $payments->map->only(['id', 'receipt_no', 'amount', 'method', 'paid_at']),
            'can_collect' => $this->canCollect($request->user()) && $customer->status !== 'left',
        ]);
    }

    public function storePayment(Request $request, Customer $customer): JsonResponse
    {
        abort_unless($this->canCollect($request->user()), 403, 'বিল নেওয়ার অনুমতি নেই');
        if ($customer->status === 'left') {
            return $this->fail('কাস্টমার কানেকশন ছেড়ে গেছে। অফিসে যোগাযোগ করুন।', 409);
        }
        $data = PaymentRules::validate($request, self::METHODS, backdate: false);
        $payment = $this->billing->pay($customer, (float) $data['amount'], $data['method'], $request->user()->id, now(), $data['reference'] ?? null, $data['note'] ?? null);

        return $this->ok(new PaymentResource($payment->load(['customer', 'collector', 'allocations.invoice'])), "পেমেন্ট নেওয়া হয়েছে, রসিদ {$payment->receipt_no}", [], 201);
    }

    /** নিজের নেওয়া পেমেন্ট, এক দিনের (ডিফল্ট আজ) */
    public function payments(Request $request): JsonResponse
    {
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']])['date'] ?? today()->toDateString();
        $day = Carbon::parse($date);
        $payments = Payment::with('customer')->where('collected_by', $request->user()->id)
            ->whereBetween('paid_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
            ->latest('paid_at')->latest('id')->get();
        $verified = $payments->where('status', 'verified');

        return $this->ok([
            'date' => $date,
            'total' => round((float) $verified->sum('amount'), 2),
            'count' => $verified->count(),
            'by_method' => $verified->groupBy('method')->map(fn ($rows) => round((float) $rows->sum('amount'), 2)),
            'payments' => PaymentResource::collection($payments)->resolve($request),
        ]);
    }

    public function payment(Request $request, Payment $payment): JsonResponse
    {
        abort_unless($payment->collected_by === $request->user()->id, 404);

        return $this->ok(new PaymentResource($payment->load(['customer', 'collector', 'allocations.invoice'])));
    }

    private function canCollect(User $user): bool
    {
        return $user->hasAnyRole(self::COLLECT_ROLES);
    }

    private function summary(Customer $c): array
    {
        $service = $c->services->first();

        return $c->only(['id', 'code', 'name', 'mobile', 'status']) + [
            'balance' => (float) $c->balance,
            'area' => $c->area ? collect([$c->area->parent?->name, $c->area->name])->filter()->implode(' → ') : null,
            'package' => $service?->package->name,
            'expiry_at' => $service?->expiry_at?->toIso8601String(),
        ];
    }
}
