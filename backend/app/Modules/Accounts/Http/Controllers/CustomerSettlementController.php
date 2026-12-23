<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\MoneyRouter;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Billing\Http\Resources\InvoiceResource;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Http\Controllers\DeviceController;
use App\Modules\Inventory\Models\CustomerDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** কাস্টমার ছেড়ে গেলে এক পাতায় শেষ হিসাব: বকেয়া বা অগ্রিম, ফেরত আনার ডিভাইস, জামানত, টাকা ফেরত */
class CustomerSettlementController extends Controller
{
    use ApiResponse;

    public function show(Request $request, Customer $customer): JsonResponse
    {
        $devices = CustomerDevice::with(['product:id,name,device_type', 'serial:id,serial,mac'])->where('customer_id', $customer->id)->where('ownership', '!=', 'sold')
            ->where(fn ($q) => $q->where('status', 'installed')->orWhere(fn ($w) => $w->where('deposit', '>', 0)->where('deposit_refunded', false)))->get();
        $refunds = Voucher::with(['money:id,name', 'creator:id,name'])->where('type', 'refund')->where('customer_id', $customer->id)->latest('id')->get();
        $deposits = round((float) $devices->where('deposit_refunded', false)->sum('deposit'), 2);

        return $this->ok([
            'status' => $customer->status, 'left_at' => $customer->left_at?->toDateString(), 'balance' => (float) $customer->balance,
            'due' => max(0, (float) $customer->balance), 'advance' => max(0, -(float) $customer->balance), 'refundable' => self::refundable($customer), 'deposits' => $deposits,
            // সব মিলিয়ে: + কাস্টমার দেবে, − কাস্টমার পাবে
            'net' => round((float) $customer->balance - $deposits, 2),
            'invoices' => InvoiceResource::collection(Invoice::where('customer_id', $customer->id)->whereIn('status', Invoice::OPEN)->orderBy('due_date')->get())->resolve($request),
            'devices' => $devices->map(fn (CustomerDevice $d) => DeviceController::device($d)),
            'refunds' => $refunds->map(fn (Voucher $v) => VoucherController::row($v)),
        ]);
    }

    public function refund(Request $request, Customer $customer, VoucherService $vouchers): JsonResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01', 'max:9999999'], 'money_account_id' => ['required', 'integer'], 'reference' => ['nullable', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:300']]);
        MoneyRouter::check($data['money_account_id'], $request->user());
        $voucher = $vouchers->create('refund', $data + ['date' => today()->toDateString(), 'customer_id' => $customer->id, 'payee' => $customer->name], $request->user());

        return $this->ok(['id' => $voucher->id, 'voucher_no' => $voucher->voucher_no], "কাস্টমারকে ৳{$voucher->amount} ফেরত লেখা হয়েছে ({$voucher->voucher_no})", [], 201);
    }

    /** কত ফেরত দেওয়া যায়: জমা থাকা টাকার যতটুকু কোনো বিলে বসেনি */
    private static function refundable(Customer $customer): float
    {
        return max(0, round(min(-(float) $customer->balance, (float) Payment::where('customer_id', $customer->id)->where('status', 'verified')->sum('unallocated')), 2));
    }
}
