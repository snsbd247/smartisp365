<?php

namespace App\Modules\Payment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Payment\Models\GatewayTransaction;
use App\Modules\Payment\Services\GatewaySettings;
use App\Modules\Payment\Services\OnlinePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Studio → বিলিং → অনলাইন ট্রানজেকশন: প্রতিটা অনলাইন পেমেন্টের চেষ্টা, সারাংশ, "এখনই যাচাই" */
class OnlineTransactionController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter.status' => ['nullable', Rule::in(GatewayTransaction::STATUSES)],
            'filter.gateway' => ['nullable', 'string', 'max:20'],
            'filter.source' => ['nullable', 'in:portal,quick_pay,hotspot'],
            'filter.customer_id' => ['nullable', 'integer'],
            'filter.search' => ['nullable', 'string', 'max:50'],
            'filter.from' => ['nullable', 'date'],
            'filter.to' => ['nullable', 'date'],
        ])['filter'] ?? [];
        $page = GatewayTransaction::with(['customer:id,code,name,mobile', 'payment:id,receipt_no'])
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['gateway'] ?? null, fn ($q, $v) => $q->where('gateway', $v))
            ->when($f['source'] ?? null, fn ($q, $v) => $q->where('source', $v))
            ->when($f['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where(fn ($q) => $q->where('ref', 'like', "%{$v}%")->orWhere('gateway_trx_id', 'like', "%{$v}%")
                ->orWhere('payer', 'like', "%{$v}%")->orWhereHas('customer', fn ($c) => $c->where('code', $v)->orWhere('name', 'like', "%{$v}%")->orWhere('mobile', 'like', "%{$v}%"))))
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (GatewayTransaction $t) => self::row($t))->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function summary(): JsonResponse
    {
        $success = fn ($from) => GatewayTransaction::where('status', 'success')->where('completed_at', '>=', $from);

        return $this->ok([
            'today' => ['count' => $success(today())->count(), 'amount' => (float) $success(today())->sum('amount')],
            'month' => ['count' => $success(now()->startOfMonth())->count(), 'amount' => (float) $success(now()->startOfMonth())->sum('amount')],
            'pending' => GatewayTransaction::where('status', 'initiated')->count(),
            'failed_today' => GatewayTransaction::whereIn('status', ['failed', 'expired'])->where('created_at', '>=', today())->count(),
            'gateways' => GatewaySettings::available(),
        ]);
    }

    /** গেটওয়েকে এখনই জিজ্ঞেস করা (callback না এলে) */
    public function verify(GatewayTransaction $transaction, OnlinePaymentService $payments): JsonResponse
    {
        if ($transaction->status !== 'initiated') {
            return $this->fail('এই লেনদেন আগেই মিটে গেছে', 409);
        }
        $trx = $payments->check($transaction)->load(['customer:id,code,name,mobile', 'payment:id,receipt_no']);
        $message = match ($trx->status) {
            'success' => $trx->purpose === 'hotspot' ? 'পেমেন্ট পাওয়া গেছে, ভাউচার তৈরি হয়েছে' : 'পেমেন্ট পাওয়া গেছে, কাস্টমারের হিসাবে জমা হয়েছে',
            'initiated' => 'গেটওয়েতে এখনো পরিশোধ হয়নি',
            default => 'পরিশোধ হয়নি: '.$trx->error,
        };

        return $this->ok(self::row($trx), $message);
    }

    public static function row(GatewayTransaction $t): array
    {
        return [
            'id' => $t->id, 'ref' => $t->ref, 'gateway' => $t->gateway, 'gateway_label' => GatewaySettings::LABELS[$t->gateway] ?? $t->gateway,
            'sandbox' => $t->sandbox, 'source' => $t->source, 'buyer_mobile' => $t->meta['hotspot']['mobile'] ?? null, 'amount' => $t->amount, 'status' => $t->status,
            'trx_id' => $t->gateway_trx_id, 'payer' => $t->payer, 'error' => $t->error, 'checks' => $t->checks,
            'customer' => $t->customer ? $t->customer->only(['id', 'code', 'name', 'mobile']) : null,
            'payment' => $t->payment ? $t->payment->only(['id', 'receipt_no']) : null,
            'created_at' => $t->created_at?->toIso8601String(), 'completed_at' => $t->completed_at?->toIso8601String(),
            'checked_at' => $t->checked_at?->toIso8601String(),
        ];
    }
}
