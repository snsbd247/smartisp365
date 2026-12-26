<?php

namespace App\Modules\Payment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Support\CustomerLogin;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\HotspotVoucherSale;
use App\Modules\Notification\Services\SmsService;
use App\Modules\Notification\Services\SmsSettings;
use App\Modules\Payment\Models\GatewayTransaction;
use App\Modules\Payment\Services\GatewaySettings;
use App\Modules\Payment\Services\OnlinePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * কাস্টমারের অনলাইন পেমেন্ট: পোর্টাল (`customer/pay`), ওয়েবসাইটের Quick Pay (`public/quick-pay`),
 * গেটওয়ে থেকে ফেরা (`pay/callback`), SSLCommerz IPN, ফলাফল (`public/pay/status`) ও টেস্ট গেটওয়ের পেজ।
 */
class PayController extends Controller
{
    use ApiResponse;

    public function __construct(private OnlinePaymentService $payments) {}

    public function options(): JsonResponse
    {
        $settings = GatewaySettings::all();

        return $this->ok(['gateways' => GatewaySettings::available(), 'min' => (float) $settings['min_amount'], 'max' => (float) $settings['max_amount']]);
    }

    /** Quick Pay: কাস্টমার আইডি দিলে নামের আভাস (ঢাকা) ও বকেয়া */
    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.required' => 'কাস্টমার আইডি দিন']);
        $customer = CustomerLogin::find($data['code']);
        if (! $customer) {
            return $this->fail('এই আইডিতে কোনো কাস্টমার পাওয়া যায়নি', 404, ['code' => ['এই আইডিতে কোনো কাস্টমার পাওয়া যায়নি']]);
        }

        return $this->ok(['code' => $customer->code, 'name' => self::mask($customer->name), 'due' => max(0.0, (float) $customer->balance)]);
    }

    public function quickPay(Request $request): JsonResponse
    {
        $data = $this->validatePay($request, ['code' => ['required', 'string', 'max:30']]);
        $customer = CustomerLogin::find($data['code']);
        if (! $customer) {
            return $this->fail('এই আইডিতে কোনো কাস্টমার পাওয়া যায়নি', 404, ['code' => ['এই আইডিতে কোনো কাস্টমার পাওয়া যায়নি']]);
        }
        [$trx, $url] = $this->payments->start($customer, (float) $data['amount'], $data['gateway'], 'quick_pay',
            OnlinePaymentService::safeBase($data['base'] ?? null, $request), $request->ip());

        return $this->ok(['url' => $url, 'ref' => $trx->ref]);
    }

    /** পোর্টালে লগিন করা কাস্টমার */
    public function portalPay(Request $request): JsonResponse
    {
        $data = $this->validatePay($request);
        [$trx, $url] = $this->payments->start($request->user('customer'), (float) $data['amount'], $data['gateway'], 'portal',
            OnlinePaymentService::safeBase($data['base'] ?? null, $request), $request->ip());

        return $this->ok(['url' => $url, 'ref' => $trx->ref]);
    }

    /** গেটওয়ে থেকে কাস্টমারের ব্রাউজার ফেরে → ফল মিলিয়ে ফলাফলের পেজে পাঠানো */
    public function callback(Request $request, string $gateway, string $ref): RedirectResponse|Response
    {
        $trx = GatewayTransaction::withoutGlobalScopes()->where('ref', $ref)->where('gateway', $gateway)->first();
        if (! $trx) {
            return response('পেমেন্ট পাওয়া যায়নি', 404);
        }
        $trx = $this->payments->callback($trx, $request);

        return redirect()->away($trx->meta['return'] ?? '/');
    }

    /** SSLCommerz এর IPN (সার্ভার থেকে সার্ভারে) — কাস্টমার ফিরে না এলেও জমা হয় */
    public function ipn(Request $request, string $gateway): Response
    {
        $trx = GatewayTransaction::withoutGlobalScopes()->where('gateway', $gateway)->where('ref', (string) $request->input('tran_id'))->first();
        if ($trx) {
            $this->payments->callback($trx, $request);
        }

        return response('OK');
    }

    /** ফলাফলের পেজ (পোর্টাল ও Quick Pay) — ref এলোমেলো, তাই লগিন ছাড়াই */
    public function status(Request $request, string $ref): JsonResponse
    {
        // অফিসের কেউ লগিন থাকলেও (অন্য ব্রাঞ্চ) কাস্টমার যেন বাদ না পড়ে
        $trx = GatewayTransaction::withoutGlobalScopes()->with(['customer' => fn ($q) => $q->withoutGlobalScopes(), 'payment' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('ref', $ref)->first();
        if (! $trx) {
            return $this->fail('পেমেন্ট পাওয়া যায়নি', 404);
        }

        // নিজের পোর্টালে লগিন থাকলে পুরো নাম (স্লিপেও), না থাকলে ঢাকা
        $self = $trx->customer_id && $request->user('customer')?->id === $trx->customer_id;

        return $this->ok([
            'ref' => $trx->ref,
            'status' => $trx->status,
            'amount' => $trx->amount,
            'gateway' => $trx->gateway,
            'gateway_label' => GatewaySettings::LABELS[$trx->gateway] ?? $trx->gateway,
            'sandbox' => $trx->sandbox,
            'source' => $trx->source,
            'trx_id' => $trx->gateway_trx_id,
            'receipt_no' => $trx->payment?->receipt_no,
            'paid_at' => $trx->completed_at?->toIso8601String(),
            'created_at' => $trx->created_at?->toIso8601String(),
            'customer' => $trx->customer ? ['code' => $trx->customer->code, 'name' => $self ? $trx->customer->name : self::mask($trx->customer->name)] : null,
            'due' => $trx->status === 'success' && $trx->customer ? max(0.0, (float) $trx->customer->balance) : null,
            'purpose' => $trx->purpose,
            'voucher' => $trx->purpose === 'hotspot' && $trx->status === 'success' ? self::voucher($trx) : null,
            'account' => $trx->purpose === 'hotspot' && $trx->status === 'success' ? self::account($trx) : null,
            'error' => in_array($trx->status, ['failed', 'cancelled', 'expired'], true) ? $trx->error : null,
        ]);
    }

    /** কেনা WiFi কোড; ready = রাউটারে পৌঁছেছে, এখন লগিন করা যাবে */
    private static function voucher(GatewayTransaction $trx): ?array
    {
        $voucher = HotspotVoucher::with('package')->whereRelation('sale', 'gateway_transaction_id', $trx->id)->first();

        return $voucher ? ['code' => $voucher->code, 'package' => $voucher->package->name, 'validity' => $voucher->package->validity, 'validity_unit' => $voucher->package->validity_unit,
            'ready' => $voucher->sync_status === 'synced', 'login' => $trx->meta['hotspot']['login'] ?? null] : null;
    }

    /**
     * WiFi কোড কেনার পর পোর্টালের আইডি। এই কেনাতেই তৈরি হলে তবেই আইডি ও পাসওয়ার্ড দেখানো হয়;
     * আগের আইডিতে যোগ হলে শুধু SMS এ যায়, যাতে অন্যের নম্বর লিখে তার আইডি জানা না যায়।
     */
    private static function account(GatewayTransaction $trx): ?array
    {
        $sale = HotspotVoucherSale::with('customer')->where('gateway_transaction_id', $trx->id)->first();
        if (! $sale?->customer) {
            return null;
        }
        $show = $sale->new_customer && $sale->customer->portal_password === null;

        return ['new' => $sale->new_customer, 'code' => $show ? $sale->customer->code : null, 'password' => $show ? $sale->customer->mobile : null,
            'sms' => SmsSettings::live() && SmsService::template('hotspot_code') !== null];
    }

    /** টেস্ট গেটওয়ের পেজ — "সফল / ব্যর্থ / বাতিল" (শুধু PAYMENT_TEST_GATEWAY=true হলে) */
    public function testPage(string $ref): Response
    {
        $trx = GatewayTransaction::withoutGlobalScopes()->with('customer')->where('ref', $ref)->where('gateway', 'test')->first();
        if (! GatewaySettings::testEnabled() || ! $trx || $trx->status !== 'initiated') {
            return response('পেমেন্ট পাওয়া যায়নি', 404);
        }
        $callback = e($trx->meta['callback'] ?? '');
        $company = e((string) (Setting::get('company', 'name') ?: config('app.name')));
        $amount = e(number_format($trx->amount, 2));
        $who = e($trx->customer ? $trx->customer->code.' · '.self::mask($trx->customer->name) : 'WiFi ভাউচার');
        $button = fn (string $status, string $label, string $color) => "<a href=\"{$callback}?status={$status}\" style=\"display:block;margin:10px 0;padding:14px;border-radius:8px;background:{$color};color:#fff;text-decoration:none;font-size:17px\">{$label}</a>";
        $buttons = $button('success', 'সফল পেমেন্ট', '#2e7d32').$button('failure', 'ব্যর্থ পেমেন্ট', '#c62828').$button('cancel', 'বাতিল', '#757575');
        $ref = e($trx->ref);

        return response(<<<HTML
            <!DOCTYPE html>
            <html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
            <title>টেস্ট পেমেন্ট</title></head>
            <body style="font-family:system-ui,sans-serif;background:#f5f7fa;margin:0;padding:24px">
            <div style="max-width:380px;margin:40px auto;background:#fff;border-radius:12px;padding:24px;text-align:center;box-shadow:0 2px 12px rgba(0,0,0,.08)">
            <div style="background:#fff3cd;color:#8a6d00;border-radius:6px;padding:8px;margin-bottom:16px">টেস্ট গেটওয়ে — আসল টাকা কাটা হবে না</div>
            <div style="color:#666">{$company}</div>
            <div style="font-size:32px;font-weight:700;margin:8px 0">৳ {$amount}</div>
            <div style="color:#666;margin-bottom:16px">{$who} · {$ref}</div>
            {$buttons}
            </div></body></html>
            HTML)->header('Content-Type', 'text/html; charset=utf-8');
    }

    private function validatePay(Request $request, array $extra = []): array
    {
        return $request->validate($extra + [
            'amount' => ['required', 'numeric', 'min:1', 'max:9999999'],
            'gateway' => ['required', 'string', 'max:20'],
            'base' => ['nullable', 'string', 'max:255'],
        ], ['amount.required' => 'টাকার পরিমাণ দিন', 'gateway.required' => 'কীভাবে দেবেন বাছুন']);
    }

    /** নাম ঢেকে দেখানো: "করিম উদ্দিন" → "ক***ম উ***ন" */
    public static function mask(string $name): string
    {
        return collect(preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY))->map(function (string $word) {
            $length = mb_strlen($word);

            return $length <= 2 ? mb_substr($word, 0, 1).'*' : mb_substr($word, 0, 1).'***'.mb_substr($word, -1);
        })->implode(' ');
    }
}
