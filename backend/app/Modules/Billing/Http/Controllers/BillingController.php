<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Services\MoneyRouter;
use App\Modules\Accounts\Services\MushakService;
use App\Modules\Accounts\Services\MushakView;
use App\Modules\Accounts\Support\Mushak;
use App\Modules\Billing\Http\Resources\InvoiceResource;
use App\Modules\Billing\Http\Resources\PaymentResource;
use App\Modules\Billing\Models\CustomerTransaction;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Billing\Support\PaymentRules;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\ApprovalService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Studio → বিলিং */
class BillingController extends Controller
{
    use ApiResponse;

    private const REASON = ['required', 'string', 'max:200'];

    public function __construct(private BillingService $billing) {}

    // ── বিল ────────────────────────────────────────────────

    public function invoices(Request $request): JsonResponse
    {
        $filter = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.search' => ['nullable', 'string', 'max:100'],
            'filter.status' => ['nullable', 'in:unpaid,partial,paid,cancelled'],
            'filter.overdue' => ['nullable', 'boolean'],
            'filter.customer_id' => ['nullable', 'integer'],
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d'],
        ])['filter'] ?? [];

        $query = Invoice::with('customer')
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['overdue'] ?? null, fn ($q) => $q->whereIn('status', Invoice::OPEN)->where('due_date', '<', today()))
            ->when($filter['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($filter['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v)))
            ->when($filter['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', Carbon::parse($v)->endOfDay()));
        $this->search($query, $filter['search'] ?? null, 'number');

        return $this->paginated($query->latest('id')->paginate($this->perPage($request)), InvoiceResource::class);
    }

    public function invoice(Invoice $invoice): JsonResponse
    {
        return $this->ok(new InvoiceResource($invoice->load(['customer', 'items', 'allocations.payment'])));
    }

    /** মূসক-৬.৩ (কর চালানপত্র) ছাপার তথ্য */
    public function challan(Invoice $invoice, MushakView $view): JsonResponse
    {
        if (! Mushak::enabled()) {
            return $this->fail(Mushak::NEEDS_BIN, 409);
        }

        return $this->ok($view->challan($invoice->load(['customer', 'items'])));
    }

    /** BIN পরে দেওয়া হয়েছে বা পুরোনো বিল — চালান নম্বর এখন বসানো */
    public function issueChallan(Invoice $invoice, MushakService $mushak, MushakView $view): JsonResponse
    {
        $invoice = $mushak->issue($invoice);

        return $this->ok($view->challan($invoice->load(['customer', 'items'])), 'চালান তৈরি হয়েছে');
    }

    public function storeInvoice(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.description' => ['required', 'string', 'max:200'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'items.*.item_type' => ['required', 'in:otc,other,previous_due'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $items = array_map(fn ($item) => [$item['description'], (float) $item['amount'], $item['item_type']], $data['items']);
        $invoice = $this->billing->manualInvoice($customer, $items, Carbon::parse($data['due_date']), (float) ($data['discount'] ?? 0), $data['note'] ?? null);

        return $this->ok(new InvoiceResource($invoice), 'বিল তৈরি হয়েছে', [], 201);
    }

    public function cancelInvoice(Request $request, Invoice $invoice): JsonResponse
    {
        $this->billing->cancelInvoice($invoice, $request->validate(['reason' => self::REASON])['reason']);

        return $this->ok(null, 'বিল বাতিল হয়েছে');
    }

    /**
     * বিল মওকুফ। একটা বিলে মোট মওকুফ সেটিংসের সীমা ছাড়ালে অনুমোদনের অনুরোধ যায় (billing.approve থাকলে লাগে না)।
     * অনুমোদন হলে ApprovalService → BillingService::approveWaiver
     */
    public function waiveInvoice(Request $request, Invoice $invoice, ApprovalService $approvals): JsonResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01', 'max:9999999'], 'reason' => self::REASON]);
        $amount = round((float) $data['amount'], 2);
        if (! in_array($invoice->status, Invoice::OPEN, true) || $amount > $invoice->due) {
            return $this->fail('মওকুফ বিলের বাকি টাকার চেয়ে বেশি হতে পারবে না', 409);
        }
        if ($approvals->hasPending('bill_waiver', $invoice)) {
            return $this->fail('এই বিলের মওকুফের একটা অনুরোধ অনুমোদনের অপেক্ষায় আছে', 409);
        }
        if (! $request->user()->can('billing.approve') && $invoice->waived + $amount > (float) BillingSettings::get('waiver_approval_above')) {
            $approvals->request('bill_waiver', $amount, $data['reason'], ['invoice_number' => $invoice->number, 'invoice_due' => $invoice->due],
                $invoice, $invoice->customer()->withoutGlobalScopes()->first());

            return $this->ok(['pending' => true], 'অঙ্কটা সীমার বেশি, তাই অনুমোদনের জন্য পাঠানো হয়েছে', [], 202);
        }
        $this->billing->waiveInvoice($invoice, $amount, $data['reason']);

        return $this->ok(['pending' => false], 'বিল মওকুফ হয়েছে');
    }

    // ── পেমেন্ট ────────────────────────────────────────────

    public function payments(Request $request): JsonResponse
    {
        $filter = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.search' => ['nullable', 'string', 'max:100'],
            'filter.method' => ['nullable', 'string', 'max:20'],
            'filter.status' => ['nullable', 'in:verified,void'],
            'filter.collected_by' => ['nullable', 'integer'],
            'filter.customer_id' => ['nullable', 'integer'],
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d'],
        ])['filter'] ?? [];

        $query = Payment::with(['customer', 'collector'])
            ->when($filter['from'] ?? null, fn ($q, $v) => $q->where('paid_at', '>=', Carbon::parse($v)))
            ->when($filter['to'] ?? null, fn ($q, $v) => $q->where('paid_at', '<=', Carbon::parse($v)->endOfDay()));
        foreach (['method', 'status', 'collected_by', 'customer_id'] as $column) {
            $query->when($filter[$column] ?? null, fn ($q, $v) => $q->where($column, $v));
        }
        $this->search($query, $filter['search'] ?? null, 'receipt_no', 'reference');
        $total = (float) (clone $query)->where('status', 'verified')->sum('amount');
        $page = $query->latest('paid_at')->latest('id')->paginate($this->perPage($request));

        return $this->ok(PaymentResource::collection($page->items()), '', [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'amount' => round($total, 2),
        ]);
    }

    public function collectors(Request $request): JsonResponse
    {
        return $this->ok(User::whereIn('id', Payment::select('collected_by')->distinct())->orderBy('name')->get(['id', 'name']));
    }

    public function payment(Payment $payment): JsonResponse
    {
        return $this->ok(new PaymentResource($payment->load(['customer', 'collector', 'allocations.invoice'])));
    }

    public function storePayment(Request $request, Customer $customer): JsonResponse
    {
        $data = PaymentRules::validate($request);
        $account = MoneyRouter::check($request->integer('money_account_id') ?: null, $request->user());

        $paidAt = empty($data['paid_at']) || $data['paid_at'] === today()->toDateString() ? now() : Carbon::parse($data['paid_at'])->setTimeFrom(now());
        $payment = $this->billing->pay($customer, (float) $data['amount'], $data['method'], $request->user()->id, $paidAt, $data['reference'] ?? null, $data['note'] ?? null, $account?->id);

        return $this->ok(new PaymentResource($payment), "পেমেন্ট নেওয়া হয়েছে, রসিদ {$payment->receipt_no}", [], 201);
    }

    public function voidPayment(Request $request, Payment $payment): JsonResponse
    {
        $this->billing->voidPayment($payment, $request->validate(['reason' => self::REASON])['reason'], $request->user()->id);

        return $this->ok(null, 'পেমেন্ট বাতিল হয়েছে');
    }

    public function ledger(Request $request, Customer $customer): JsonResponse
    {
        $page = CustomerTransaction::where('customer_id', $customer->id)->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->items(), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    // ── সেটিংস ─────────────────────────────────────────────

    public function settings(): JsonResponse
    {
        return $this->ok(BillingSettings::all());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'auto_invoice' => ['required', 'boolean'],
            'invoice_days_before' => ['required', 'integer', 'between:0,28'],
            'auto_suspend' => ['required', 'boolean'],
            'default_grace_days' => ['required', 'integer', 'between:0,60'],
            'first_due_days' => ['required', 'integer', 'between:0,60'],
            'renew_from' => ['required', 'in:payment,expiry'],
            'vat_percent' => ['required', 'numeric', 'between:0,50'],
            'vat_mode' => ['required', 'in:exclusive,inclusive'],
            'waiver_approval_above' => ['required', 'numeric', 'between:0,9999999'],
            'temp_extend_max_days' => ['required', 'integer', 'between:0,15'],
        ]);
        $old = BillingSettings::all();
        $changed = array_filter($data, fn ($value, $key) => $value != $old[$key], ARRAY_FILTER_USE_BOTH);
        Setting::withoutEvents(function () use ($changed) {
            foreach ($changed as $key => $value) {
                Setting::put(BillingSettings::GROUP, $key, $value);
            }
        });
        if ($changed) {
            AuditLogger::log('settings_updated', null, array_intersect_key($old, $changed), $changed + ['group' => BillingSettings::GROUP]);
        }

        return $this->ok(BillingSettings::all(), 'বিলিং সেটিংস সংরক্ষণ হয়েছে');
    }

    private function search($query, ?string $search, string ...$columns): void
    {
        if (! $search = trim((string) $search)) {
            return;
        }
        $like = '%'.addcslashes($search, '%_\\').'%';
        $query->where(function ($w) use ($like, $columns) {
            foreach ($columns as $column) {
                $w->orWhere($column, 'like', $like);
            }
            $w->orWhereHas('customer', fn ($c) => $c->where(fn ($x) => $x->where('code', 'like', $like)->orWhere('name', 'like', $like)->orWhere('mobile', 'like', $like)));
        });
    }
}
