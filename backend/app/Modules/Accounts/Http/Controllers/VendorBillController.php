<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\VendorBill;
use App\Modules\Accounts\Services\Journal;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Accounts\Support\AccountSettings;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Inventory\Models\Vendor;
use App\Modules\Inventory\Services\PurchaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Studio → অ্যাকাউন্টস → ভেন্ডর ও Upstream বিল (মাল ছাড়া বিল; তালিকা, লেজার ও পেমেন্ট Inventory/PurchaseController এ) */
class VendorBillController extends Controller
{
    use ApiResponse;

    public function __construct(private PurchaseService $purchases) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.vendor_id' => ['nullable', 'integer'], 'filter.status' => ['nullable', 'in:active,cancelled'], 'filter.from' => ['nullable', 'date'], 'filter.to' => ['nullable', 'date']])['filter'] ?? [];
        $query = VendorBill::query()->when($f['vendor_id'] ?? null, fn ($q, $v) => $q->where('vendor_id', $v))->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('date', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('date', '<=', $v));
        $total = round((float) (clone $query)->where('status', 'active')->sum('amount'), 2);
        $page = $query->with(['vendor:id,name', 'account:id,name', 'creator:id,name'])->latest('date')->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (VendorBill $b) => $b->only(['id', 'bill_no', 'supplier_challan_no', 'amount', 'vat_amount', 'note', 'status', 'cancel_reason', 'is_auto'])
            + ['date' => $b->date->toDateString(), 'month' => $b->month?->format('Y-m'), 'vendor' => $b->vendor->only(['id', 'name']), 'account' => $b->account->name, 'by' => $b->creator?->name])->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'amount' => $total]);
    }

    public function store(Request $request, Vendor $vendor): JsonResponse
    {
        $locked = AccountSettings::get('locked_until');
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'], 'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($locked ? ["after:{$locked}"] : [])],
            'month' => ['nullable', 'date_format:Y-m'], 'account_id' => ['nullable', 'integer', $this->expense()], 'bill_no' => ['nullable', 'string', 'max:50'], 'note' => ['nullable', 'string', 'max:500'],
            // মূসক-৬.১: amount ভ্যাটসহ মোট, vat_amount তার ভেতরের রেয়াতযোগ্য অংশ
            'vat_amount' => ['nullable', 'numeric', 'min:0', 'lte:amount'], 'supplier_challan_no' => ['nullable', 'string', 'max:40'],
        ], ['date.after' => 'এই তারিখ পর্যন্ত হিসাব বন্ধ করা আছে', 'vat_amount.lte' => 'ভ্যাটের টাকা বিলের মোট টাকার চেয়ে বেশি হতে পারবে না']);
        $data['account_id'] ??= $vendor->monthly_account_id ?? app(Journal::class)->id('bandwidth');
        $data['month'] = empty($data['month']) ? null : Carbon::createFromFormat('!Y-m', $data['month'])->toDateString();
        $this->purchases->bill($vendor, $data);

        return $this->ok(['balance' => $vendor->refresh()->balance], 'বিল লেখা হয়েছে', [], 201);
    }

    public function cancel(Request $request, VendorBill $bill): JsonResponse
    {
        $this->purchases->cancelBill($bill, $request->validate(['reason' => ['required', 'string', 'max:300']])['reason']);

        return $this->ok(null, 'বিল বাতিল হয়েছে');
    }

    /** প্রতি মাসে নিজে থেকে যে বিল হবে (Upstream); 0 = বন্ধ */
    public function monthly(Request $request, Vendor $vendor): JsonResponse
    {
        $data = $request->validate(['monthly_bill' => ['required', 'numeric', 'min:0', 'max:999999999'], 'monthly_account_id' => ['nullable', 'integer', $this->expense()]]);
        $vendor->update($data);

        return $this->ok($vendor, $vendor->monthly_bill > 0 ? 'প্রতি মাসে নিজে থেকে বিল হবে' : 'মাসিক বিল বন্ধ করা হয়েছে');
    }

    private function expense()
    {
        return Rule::exists('accounts', 'id')->where(fn ($q) => $q->whereIn('type', ['expense', 'asset'])->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('subtype')->orWhere('subtype', '!=', 'cash'))->where(fn ($w) => $w->whereNull('system_key')->orWhereNotIn('system_key', VoucherService::CONTROL)));
    }
}
