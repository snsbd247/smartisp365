<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Billing\Models\CustomerTransaction;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Xlsx;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * কাস্টমার স্টেটমেন্ট: তারিখের মধ্যে শুরুর ব্যালেন্স, প্রতিটি বিল/পেমেন্ট/সমন্বয়, শেষের ব্যালেন্স।
 * ব্যালেন্স = বকেয়া (ধনাত্মক) বা অগ্রিম (ঋণাত্মক)। লেজার (customer_transactions) থেকে আসে, তাই সবসময় মেলে।
 */
class StatementController extends Controller
{
    use ApiResponse;

    private const TYPES = ['invoice' => 'বিল', 'payment' => 'পেমেন্ট', 'adjustment' => 'সমন্বয়', 'refund' => 'পেমেন্ট বাতিল', 'cash_refund' => 'টাকা ফেরত'];

    public function show(Request $request, Customer $customer): JsonResponse
    {
        return $this->ok($this->build($request, $customer));
    }

    public function export(Request $request, Customer $customer): BinaryFileResponse
    {
        $data = $this->build($request, $customer);
        $rows = [['', '', 'শুরুর ব্যালেন্স', '', '', '', $data['opening']]];
        foreach ($data['rows'] as $row) {
            $rows[] = [Carbon::parse($row['date'])->format('d-m-Y'), self::TYPES[$row['type']] ?? $row['type'], $row['note'], $row['ref'], $row['debit'], $row['credit'], $row['balance']];
        }
        $rows[] = ['', '', 'মোট / শেষের ব্যালেন্স', '', $data['debit'], $data['credit'], $data['closing']];

        return Xlsx::download("statement-{$customer->code}-{$data['from']}-{$data['to']}.xlsx",
            ['তারিখ', 'ধরন', 'বিবরণ', 'রেফারেন্স', 'বিল (ডেবিট)', 'জমা (ক্রেডিট)', 'ব্যালেন্স'], $rows, [
                ["স্টেটমেন্ট: {$customer->code} — {$customer->name}"],
                ['সময়: '.Carbon::parse($data['from'])->format('d-m-Y').' থেকে '.Carbon::parse($data['to'])->format('d-m-Y')],
            ]);
    }

    /** @return array<string, mixed> */
    private function build(Request $request, Customer $customer): array
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = Carbon::parse($data['from'])->startOfDay();
        $to = Carbon::parse($data['to'])->endOfDay();

        $ledger = CustomerTransaction::where('customer_id', $customer->id);
        $opening = (float) ((clone $ledger)->where('created_at', '<', $from)->orderByDesc('id')->value('balance_after') ?? 0);
        $entries = (clone $ledger)->whereBetween('created_at', [$from, $to])->orderBy('id')->limit(5000)->get();

        // বিল নম্বর / রসিদ নম্বর একবারে
        $invoices = Invoice::withoutGlobalScopes()->whereIn('id', $entries->where('ref_type', 'invoice')->pluck('ref_id'))->pluck('number', 'id');
        $payments = Payment::withoutGlobalScopes()->whereIn('id', $entries->where('ref_type', 'payment')->pluck('ref_id'))->pluck('receipt_no', 'id');
        $vouchers = Voucher::whereIn('id', $entries->where('ref_type', 'voucher')->pluck('ref_id'))->pluck('voucher_no', 'id');

        $rows = $entries->map(fn (CustomerTransaction $t) => [
            'id' => $t->id,
            'date' => Carbon::parse($t->created_at)->toIso8601String(),
            'type' => $t->type,
            'note' => $t->note,
            'ref' => ['invoice' => $invoices, 'payment' => $payments, 'voucher' => $vouchers][$t->ref_type][$t->ref_id] ?? null,
            'ref_type' => $t->ref_type,
            'ref_id' => $t->ref_id,
            'debit' => (float) $t->debit,
            'credit' => (float) $t->credit,
            'balance' => (float) $t->balance_after,
        ])->values();
        $debit = round($rows->sum('debit'), 2);
        $credit = round($rows->sum('credit'), 2);

        return [
            'customer' => $customer->only(['id', 'code', 'name', 'mobile', 'address']),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'opening' => round($opening, 2),
            'debit' => $debit,
            'credit' => $credit,
            'closing' => round($opening + $debit - $credit, 2),
            'rows' => $rows,
        ];
    }
}
