<?php

namespace App\Modules\Payment\Services\Gateways;

use App\Modules\Core\Models\Setting;
use App\Modules\Customer\Models\Customer;
use App\Modules\Payment\Models\GatewayTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * SSLCommerz (v4): session তৈরি → কাস্টমার কার্ড/মোবাইল ব্যাংকিং দিয়ে দেন → success/fail/cancel এ POST ফেরত (+ IPN)।
 * ফেরত আসা ফর্ম বিশ্বাস করা হয় না — val_id দিয়ে Validation API তে যাচাই করে তবেই সফল।
 */
final class SslCommerzGateway implements PaymentGateway
{
    public const SANDBOX = 'https://sandbox.sslcommerz.com';

    public const LIVE = 'https://securepay.sslcommerz.com';

    public function __construct(private bool $sandbox, private string $storeId, private string $storePassword) {}

    public function start(GatewayTransaction $trx, Customer $customer, array $urls): StartResult
    {
        $company = Setting::get('company', 'name') ?: config('app.name');
        $res = $this->call(fn () => Http::asForm()->timeout(30)->connectTimeout(10)->post($this->base().'/gwprocess/v4/api.php', [
            'store_id' => $this->storeId,
            'store_passwd' => $this->storePassword,
            'total_amount' => number_format($trx->amount, 2, '.', ''),
            'currency' => 'BDT',
            'tran_id' => $trx->ref,
            'success_url' => $urls['callback'],
            'fail_url' => $urls['callback'],
            'cancel_url' => $urls['callback'],
            'ipn_url' => $urls['ipn'],
            'cus_name' => mb_substr($customer->name, 0, 50),
            'cus_email' => $customer->email ?: 'customer@example.com',
            'cus_add1' => mb_substr((string) $customer->address ?: 'Bangladesh', 0, 50),
            'cus_city' => 'Dhaka',
            'cus_country' => 'Bangladesh',
            'cus_phone' => $customer->mobile ?: '01700000000',
            'shipping_method' => 'NO',
            'product_name' => 'Internet bill '.$customer->code,
            'product_category' => 'Internet',
            'product_profile' => 'non-physical-goods',
            'value_a' => $customer->code,
            'value_b' => mb_substr((string) $company, 0, 50),
        ]));
        if (($res['status'] ?? null) !== 'SUCCESS' || empty($res['GatewayPageURL'])) {
            throw new GatewayException('SSLCommerz: '.self::text($res['failedreason'] ?? null, 'পেমেন্ট শুরু করা যায়নি'));
        }

        return new StartResult($res['GatewayPageURL'], $res['sessionkey'] ?? null);
    }

    public function callback(GatewayTransaction $trx, Request $request): GatewayResult
    {
        if ($request->input('tran_id') !== null && $request->input('tran_id') !== $trx->ref) {
            return GatewayResult::failed('SSLCommerz: tran_id মেলেনি');
        }
        $valId = $request->input('val_id');
        if (! is_string($valId) || $valId === '') {
            return match (strtoupper((string) $request->input('status'))) {
                'CANCELLED' => GatewayResult::cancelled(),
                'FAILED' => GatewayResult::failed('SSLCommerz: '.self::text($request->input('error'), 'পেমেন্ট হয়নি')),
                default => $this->verify($trx), // ফর্ম ছাড়া ফিরলে নিজে জিজ্ঞেস করে দেখা
            };
        }
        try {
            $res = $this->call(fn () => Http::timeout(30)->connectTimeout(10)->get($this->base().'/validator/api/validationserverAPI.php', [
                'val_id' => $valId, 'store_id' => $this->storeId, 'store_passwd' => $this->storePassword, 'v' => 1, 'format' => 'json',
            ]));
        } catch (GatewayException $e) {
            return GatewayResult::pending($e->getMessage());
        }

        return $this->element($res, $trx);
    }

    public function verify(GatewayTransaction $trx): GatewayResult
    {
        try {
            $res = $this->call(fn () => Http::timeout(30)->connectTimeout(10)->get($this->base().'/validator/api/merchantTransIDvalidationAPI.php', [
                'tran_id' => $trx->ref, 'store_id' => $this->storeId, 'store_passwd' => $this->storePassword, 'format' => 'json',
            ]));
        } catch (GatewayException $e) {
            return GatewayResult::pending($e->getMessage());
        }
        $elements = is_array($res['element'] ?? null) ? $res['element'] : [];
        foreach ($elements as $element) {
            if (in_array(strtoupper((string) ($element['status'] ?? '')), ['VALID', 'VALIDATED'], true)) {
                return $this->element($element, $trx);
            }
        }
        foreach ($elements as $element) {
            if (strtoupper((string) ($element['status'] ?? '')) === 'PENDING') {
                return GatewayResult::pending();
            }
        }
        if ($elements) {
            $status = strtoupper((string) ($elements[0]['status'] ?? ''));

            return $status === 'CANCELLED' ? GatewayResult::cancelled() : GatewayResult::failed('SSLCommerz: '.($status ?: 'পেমেন্ট হয়নি'));
        }

        return GatewayResult::pending(); // এখনো কিছু হয়নি — সময় পার হলে expired
    }

    /** Validation API এর একটা লেনদেন → ফল */
    private function element(array $res, GatewayTransaction $trx): GatewayResult
    {
        $status = strtoupper((string) ($res['status'] ?? ''));
        $meta = array_filter(['status' => $status, 'card_type' => $res['card_type'] ?? null, 'risk_level' => $res['risk_level'] ?? null]);
        if (! in_array($status, ['VALID', 'VALIDATED'], true)) {
            return $status === 'CANCELLED' ? GatewayResult::cancelled() : GatewayResult::failed('SSLCommerz: '.($status ?: 'যাচাই হয়নি'), $meta);
        }
        if (($res['tran_id'] ?? null) !== $trx->ref) {
            return GatewayResult::failed('SSLCommerz: tran_id মেলেনি', $meta);
        }
        if (($res['currency_type'] ?? $res['currency'] ?? 'BDT') !== 'BDT') {
            return GatewayResult::failed('SSLCommerz: টাকার মুদ্রা BDT নয়', $meta);
        }
        if ((string) ($res['risk_level'] ?? '0') === '1') {
            return GatewayResult::failed('SSLCommerz: ঝুঁকিপূর্ণ লেনদেন বলে ধরা হয়েছে, হাতে যাচাই করুন', $meta);
        }
        $amount = $res['currency_amount'] ?? $res['amount'] ?? null;

        return GatewayResult::success($res['bank_tran_id'] ?? $res['val_id'] ?? null, $amount !== null ? (float) $amount : null, $res['card_no'] ?? null, $meta);
    }

    /** @return array<string, mixed> */
    private function call(callable $request): array
    {
        try {
            $res = $request();
        } catch (Throwable) {
            throw new GatewayException('SSLCommerz এর সাথে যোগাযোগ করা যায়নি');
        }
        $json = $res->json();
        if (! is_array($json)) {
            throw new GatewayException('SSLCommerz থেকে বোঝার মতো উত্তর আসেনি (HTTP '.$res->status().')');
        }

        return $json;
    }

    private function base(): string
    {
        return $this->sandbox ? self::SANDBOX : self::LIVE;
    }

    private static function text(mixed $value, string $default): string
    {
        return is_string($value) && $value !== '' ? mb_substr($value, 0, 200) : $default;
    }
}
