<?php

namespace App\Modules\Payment\Services;

use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Network\Services\VoucherService;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use App\Modules\Payment\Models\GatewayTransaction;
use App\Modules\Payment\Services\Gateways\GatewayException;
use App\Modules\Payment\Services\Gateways\GatewayResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * অনলাইন পেমেন্ট (architecture.md §৭খ):
 * start → গেটওয়ে → callback (বা পরে verify) → complete → BillingService::pay (বিল শোধ, মেয়াদ, রসিদ SMS)।
 * একই লেনদেন দুবার জমা হয় না (row lock + gateway_trx_id unique + payments.reference)।
 */
class OnlinePaymentService
{
    /** এত পুরোনো হলে আর অপেক্ষা নয় — expired */
    public const EXPIRE_HOURS = 24;

    public function __construct(private BillingService $billing, private AlertCenter $alerts) {}

    /**
     * @param  string  $base  ব্রাউজারে অ্যাপের ঠিকানা (যেমন http://103.154.48.25/smartisp) — এখানেই callback ও ফলাফলের পেজ
     * @return array{0: GatewayTransaction, 1: string} লেনদেন আর গেটওয়ের পেজের URL
     */
    public function start(Customer $customer, float $amount, string $gateway, string $source, string $base, ?string $ip): array
    {
        $settings = GatewaySettings::all();
        if (! in_array($gateway, array_column(GatewaySettings::available(), 'name'), true)) {
            throw ValidationException::withMessages(['gateway' => 'এই মাধ্যমে এখন পরিশোধ করা যাচ্ছে না']);
        }
        $amount = round($amount, 2);
        if ($amount < (float) $settings['min_amount'] || $amount > (float) $settings['max_amount']) {
            throw ValidationException::withMessages(['amount' => "৳{$settings['min_amount']} থেকে ৳{$settings['max_amount']} এর মধ্যে দিন"]);
        }

        return $this->open($customer, ['source' => $source, 'customer_id' => $customer->id], $amount, $gateway, $base, $ip, $source === 'portal' ? '/account/pay/result' : '/pay/result');
    }

    /**
     * Hotspot ভাউচার কেনা (কাস্টমার নয় এমন কেউ); সফল হলে VoucherService::sellOnline কোড বানায়।
     *
     * @param  array{package_id: int, package: string, router_id: int, mobile: string, login: ?string}  $hotspot
     * @return array{0: GatewayTransaction, 1: string}
     */
    public function startVoucher(array $hotspot, float $amount, string $gateway, string $base, ?string $ip): array
    {
        if (! in_array($gateway, array_column(GatewaySettings::available(), 'name'), true)) {
            throw ValidationException::withMessages(['gateway' => 'এই মাধ্যমে এখন পরিশোধ করা যাচ্ছে না']);
        }
        $buyer = (new Customer)->forceFill(['code' => 'WIFI', 'name' => 'Hotspot', 'mobile' => $hotspot['mobile']]); // শুধু গেটওয়ের ফর্মের জন্য, সংরক্ষণ হয় না

        return $this->open($buyer, ['source' => 'hotspot', 'purpose' => 'hotspot', 'meta' => ['hotspot' => $hotspot]], round($amount, 2), $gateway, $base, $ip, '/pay/result');
    }

    /** @return array{0: GatewayTransaction, 1: string} */
    private function open(Customer $customer, array $fields, float $amount, string $gateway, string $base, ?string $ip, string $result): array
    {
        $ref = self::newRef();
        $trx = GatewayTransaction::create(['ref' => $ref, 'gateway' => $gateway, 'sandbox' => GatewaySettings::sandbox($gateway), 'amount' => $amount, 'ip' => $ip,
            'meta' => ($fields['meta'] ?? []) + ['return' => "{$base}{$result}?ref={$ref}"]] + $fields);
        try {
            $start = GatewaySettings::gateway($gateway)->start($trx, $customer, [
                'callback' => "{$base}/api/v1/pay/callback/{$gateway}/{$trx->ref}",
                'ipn' => "{$base}/api/v1/pay/ipn/{$gateway}",
                'test' => "{$base}/api/v1/pay/test/{$trx->ref}",
            ]);
        } catch (GatewayException $e) {
            $trx->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500), 'completed_at' => now()]);
            throw new HttpException(502, 'এখন পেমেন্ট শুরু করা যাচ্ছে না, একটু পরে আবার চেষ্টা করুন');
        }
        $trx->update(['gateway_payment_id' => $start->paymentId, 'meta' => $trx->meta + $start->meta]);

        return [$trx, $start->url];
    }

    /** কাস্টমার গেটওয়ে থেকে ফিরলে (বা SSLCommerz এর IPN) */
    public function callback(GatewayTransaction $trx, Request $request): GatewayTransaction
    {
        if ($trx->status !== 'initiated') {
            return $trx; // আগেই মিটে গেছে — রিফ্রেশ বা দুবার callback
        }
        try {
            $result = GatewaySettings::gateway($trx->gateway, $trx->sandbox)->callback($trx, $request);
        } catch (Throwable $e) {
            $result = GatewayResult::pending($e instanceof GatewayException ? $e->getMessage() : 'callback বোঝা যায়নি');
            if (! $e instanceof GatewayException) {
                Log::warning('online payment callback', ['ref' => $trx->ref, 'error' => $e->getMessage()]);
            }
        }

        return $this->complete($trx, $result);
    }

    /** গেটওয়েকে জিজ্ঞেস করে মেলানো — Studio এর "যাচাই করুন" ও payments:verify */
    public function check(GatewayTransaction $trx): GatewayTransaction
    {
        if ($trx->status !== 'initiated') {
            return $trx;
        }
        try {
            $result = GatewaySettings::gateway($trx->gateway, $trx->sandbox)->verify($trx);
        } catch (Throwable $e) {
            $result = GatewayResult::pending($e instanceof GatewayException ? $e->getMessage() : 'যাচাই করা যায়নি');
        }
        $trx = $this->complete($trx, $result, checked: true);
        if ($trx->status === 'initiated' && $trx->created_at->lt(now()->subHours(self::EXPIRE_HOURS))) {
            $trx->update(['status' => 'expired', 'completed_at' => now(), 'error' => $trx->error ?: 'সময়ের মধ্যে পরিশোধ হয়নি']);
        }

        return $trx;
    }

    /** @return array{checked: int, success: int} — শেষ না হওয়া লেনদেন মেলানো (প্রতি ৫ মিনিটে) */
    public function verifyPending(): array
    {
        $done = ['checked' => 0, 'success' => 0];
        GatewayTransaction::withoutGlobalScopes()->where('status', 'initiated')
            ->where('created_at', '<=', now()->subMinutes(3)) // কাস্টমার হয়তো এখনো গেটওয়ের পেজে
            ->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<=', now()->subMinutes(4)))
            ->orderBy('id')->limit(100)->get()
            ->each(function (GatewayTransaction $trx) use (&$done) {
                $done['checked']++;
                if ($this->check($trx)->status === 'success') {
                    $done['success']++;
                }
            });

        return $done;
    }

    /** গেটওয়ের ফল → লেনদেনের অবস্থা; সফল হলে টাকা জমা (একবারই) */
    public function complete(GatewayTransaction $trx, GatewayResult $result, bool $checked = false): GatewayTransaction
    {
        return DB::transaction(function () use ($trx, $result, $checked) {
            /** @var GatewayTransaction $trx */
            $trx = GatewayTransaction::withoutGlobalScopes()->lockForUpdate()->findOrFail($trx->id);
            $meta = array_merge($trx->meta ?? [], ['last' => $result->meta]);
            $base = $checked ? ['checks' => $trx->checks + 1, 'checked_at' => now()] : [];
            if ($trx->status !== 'initiated') {
                return $trx;
            }
            if ($result->status === 'pending') {
                $trx->update($base + ['meta' => $meta, 'error' => $result->error ? mb_substr($result->error, 0, 500) : $trx->error]);

                return $trx;
            }
            if ($result->status !== 'success') {
                $trx->update($base + ['status' => $result->status === 'cancelled' ? 'cancelled' : 'failed', 'meta' => $meta,
                    'error' => mb_substr((string) $result->error, 0, 500), 'completed_at' => now()]);

                return $trx;
            }

            $problem = match (true) {
                $result->amount === null => 'গেটওয়ে টাকার অঙ্ক জানায়নি',
                abs($result->amount - $trx->amount) > 0.009 => "টাকার অঙ্ক মেলেনি (চাওয়া ৳{$trx->amount}, এসেছে ৳{$result->amount})",
                $result->trxId === null || $result->trxId === '' => 'গেটওয়ে TrxID দেয়নি',
                GatewayTransaction::withoutGlobalScopes()->where('gateway', $trx->gateway)->where('gateway_trx_id', $result->trxId)->exists(),
                Payment::withoutGlobalScopes()->where('method', $trx->gateway)->where('reference', $result->trxId)->where('status', 'verified')->exists() => "TrxID {$result->trxId} আগেই জমা হয়েছে",
                default => null,
            };
            if ($problem) {
                $trx->update($base + ['status' => 'failed', 'meta' => $meta, 'error' => $problem, 'payer' => $result->payer, 'completed_at' => now()]);
                // টাকা হয়তো কেটেছে অথচ জমা হয়নি — অফিসকে জানানো
                $this->alerts->raise("payment:review:{$trx->ref}", 'online_payment', Alert::WARNING,
                    "অনলাইন পেমেন্ট {$trx->ref} হাতে দেখতে হবে: {$problem}");

                return $trx;
            }

            if ($trx->purpose === 'hotspot') {
                app(VoucherService::class)->sellOnline($trx);
                $trx->update($base + ['status' => 'success', 'gateway_trx_id' => $result->trxId, 'payer' => $result->payer, 'meta' => $meta, 'error' => null, 'completed_at' => now()]);

                return $trx;
            }

            $customer = Customer::withoutGlobalScopes()->findOrFail($trx->customer_id);
            $label = GatewaySettings::LABELS[$trx->gateway] ?? $trx->gateway;
            $payment = $this->billing->pay($customer, $trx->amount, $trx->gateway, null, now(), $result->trxId,
                "অনলাইন: {$label}".($trx->sandbox ? ' (স্যান্ডবক্স — আসল টাকা নয়)' : '')." · {$trx->ref}");
            $payment->forceFill(['gateway_transaction_id' => $trx->id])->saveQuietly();
            $trx->update($base + ['status' => 'success', 'gateway_trx_id' => $result->trxId, 'payer' => $result->payer, 'payment_id' => $payment->id,
                'meta' => $meta, 'error' => null, 'completed_at' => now()]);

            return $trx;
        });
    }

    /**
     * ব্রাউজারের দেওয়া অ্যাপের ঠিকানা — শুধু নিজের হোস্ট বা SANCTUM_STATEFUL_DOMAINS এর হোস্ট (অন্য সাইটে পাঠানো আটকাতে)।
     */
    public static function safeBase(?string $base, Request $request): string
    {
        $base = rtrim((string) $base, '/');
        $parts = parse_url($base);
        $host = isset($parts['host']) ? $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '') : null;
        $allowed = array_merge([$request->getHttpHost()], array_map('trim', (array) config('sanctum.stateful')));
        if (! $host || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || isset($parts['query']) || isset($parts['user'])
            || ! in_array(strtolower($host), array_map('strtolower', $allowed), true)) {
            return rtrim($request->getSchemeAndHttpHost().$request->getBasePath(), '/');
        }

        return $parts['scheme'].'://'.$host.rtrim($parts['path'] ?? '', '/');
    }

    /** OP + তারিখ + ১২টা এলোমেলো অক্ষর — অনুমান করা যায় না, ফলাফলের পেজে এটাই চাবি (Nagad এ সর্বোচ্চ ২০ অক্ষর) */
    public static function newRef(): string
    {
        return 'OP'.now()->format('ymd').strtoupper(Str::random(12));
    }
}
