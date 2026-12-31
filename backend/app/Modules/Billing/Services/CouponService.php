<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Coupon;
use App\Modules\Billing\Models\CouponRedemption;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** কুপনের কোড দিলে কাস্টমারের খোলা বিলে ছাড় বসে। একই কুপন এক কাস্টমারে একবারই। */
final class CouponService
{
    public function __construct(private BillingService $billing) {}

    public function find(string $code): ?Coupon
    {
        return Coupon::usable()->where('code', Str::upper(trim($code)))->first();
    }

    /** @return array{coupon: Coupon, amount: float, invoice_id: int} */
    public function redeem(Customer $customer, string $code, ?Invoice $invoice = null): array
    {
        $coupon = $this->find($code) ?? throw new ConflictHttpException('কুপনটি ঠিক নয়, মেয়াদ শেষ বা সব ব্যবহার হয়ে গেছে');
        if (CouponRedemption::where('coupon_id', $coupon->id)->where('customer_id', $customer->id)->exists()) {
            throw new ConflictHttpException('এই কাস্টমার কুপনটি আগেই ব্যবহার করেছেন');
        }
        $invoice ??= Invoice::where('customer_id', $customer->id)->whereIn('status', Invoice::OPEN)
            ->orderBy('due_date')->orderBy('id')->first();
        if (! $invoice || $invoice->due <= 0) {
            throw new ConflictHttpException('ছাড় বসানোর মতো বাকি বিল নেই');
        }
        $amount = $coupon->discountOn((float) $invoice->due);
        $given = $this->billing->applyReward($invoice, $amount, "কুপন {$coupon->code}");
        if ($given <= 0) {
            throw new ConflictHttpException('ছাড় বসানো যায়নি');
        }
        DB::transaction(function () use ($coupon, $customer, $invoice, $given) {
            CouponRedemption::create(['coupon_id' => $coupon->id, 'customer_id' => $customer->id,
                'invoice_id' => $invoice->id, 'amount' => $given, 'created_at' => now()]);
            Coupon::whereKey($coupon->id)->increment('used_count');
        });
        AuditLogger::log('coupon_used', $coupon, [], ['customer' => $customer->code, 'invoice' => $invoice->number, 'amount' => $given]);

        return ['coupon' => $coupon->refresh(), 'amount' => $given, 'invoice_id' => $invoice->id];
    }
}
