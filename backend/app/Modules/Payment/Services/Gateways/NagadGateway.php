<?php

namespace App\Modules\Payment\Services\Gateways;

use App\Modules\Customer\Models\Customer;
use App\Modules\Payment\Models\GatewayTransaction;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Nagad Merchant Checkout (v-0.2.0): initialize → complete → কাস্টমার Nagad এ পরিশোধ করেন → callback → verify।
 * পাঠানো তথ্য Nagad এর public key দিয়ে এনক্রিপ্ট আর মার্চেন্টের private key দিয়ে সই করা হয়।
 */
final class NagadGateway implements PaymentGateway
{
    public const SANDBOX = 'http://sandbox.mynagad.com:10080/remote-payment-gateway-1.0/api/dfs';

    public const LIVE = 'https://api.mynagad.com/api/dfs';

    public function __construct(
        private bool $sandbox,
        private string $merchantId,
        private string $merchantNumber,
        private string $nagadPublicKey,
        private string $merchantPrivateKey,
    ) {}

    public function start(GatewayTransaction $trx, Customer $customer, array $urls): StartResult
    {
        $dateTime = now('Asia/Dhaka')->format('YmdHis');
        $init = json_encode(['merchantId' => $this->merchantId, 'datetime' => $dateTime, 'orderId' => $trx->ref, 'challenge' => bin2hex(random_bytes(20))]);
        $res = $this->post("/check-out/initialize/{$this->merchantId}/{$trx->ref}", array_filter([
            'accountNumber' => $this->merchantNumber ?: null,
            'dateTime' => $dateTime,
            'sensitiveData' => $this->encrypt($init),
            'signature' => $this->sign($init),
        ]), $trx->ip);
        if (empty($res['sensitiveData'])) {
            throw new GatewayException('Nagad: '.self::message($res, 'পেমেন্ট শুরু করা যায়নি'));
        }
        $data = json_decode($this->decrypt($res['sensitiveData']), true);
        if (empty($data['paymentReferenceId']) || empty($data['challenge'])) {
            throw new GatewayException('Nagad: উত্তর বোঝা যায়নি');
        }

        $complete = json_encode([
            'merchantId' => $this->merchantId, 'orderId' => $trx->ref, 'currencyCode' => '050',
            'amount' => number_format($trx->amount, 2, '.', ''), 'challenge' => $data['challenge'],
        ]);
        $res = $this->post('/check-out/complete/'.$data['paymentReferenceId'], [
            'sensitiveData' => $this->encrypt($complete),
            'signature' => $this->sign($complete),
            'merchantCallbackURL' => $urls['callback'],
            'additionalMerchantInfo' => ['customer' => $customer->code],
        ], $trx->ip);
        if (($res['status'] ?? null) !== 'Success' || empty($res['callBackUrl'])) {
            throw new GatewayException('Nagad: '.self::message($res, 'পেমেন্ট শুরু করা যায়নি'));
        }

        return new StartResult($res['callBackUrl'], $data['paymentReferenceId']);
    }

    public function callback(GatewayTransaction $trx, Request $request): GatewayResult
    {
        if ($request->query('payment_ref_id') !== $trx->gateway_payment_id || ($request->query('order_id') ?? $trx->ref) !== $trx->ref) {
            return GatewayResult::failed('Nagad: payment_ref_id মেলেনি');
        }
        $status = (string) $request->query('status');
        if ($status === 'Aborted' || $status === 'Cancelled') {
            return GatewayResult::cancelled();
        }

        return $this->verify($trx); // ফেরত আসা ঠিকানা বিশ্বাস না করে Nagad কে জিজ্ঞেস করা
    }

    public function verify(GatewayTransaction $trx): GatewayResult
    {
        if (! $trx->gateway_payment_id) {
            return GatewayResult::failed('Nagad এ পেমেন্ট শুরুই হয়নি');
        }
        try {
            $res = $this->http($trx->ip)->get($this->base().'/verify/payment/'.$trx->gateway_payment_id)->json();
        } catch (Throwable) {
            return GatewayResult::pending('Nagad এর সাথে যোগাযোগ করা যায়নি');
        }
        if (! is_array($res)) {
            return GatewayResult::pending('Nagad থেকে বোঝার মতো উত্তর আসেনি');
        }
        $status = (string) ($res['status'] ?? '');
        $meta = array_filter(['status' => $status, 'statusCode' => $res['statusCode'] ?? null]);
        if ($status === 'Success') {
            if (($res['orderId'] ?? $trx->ref) !== $trx->ref) {
                return GatewayResult::failed('Nagad: orderId মেলেনি', $meta);
            }

            return GatewayResult::success($res['issuerPaymentRefNo'] ?? $trx->gateway_payment_id, isset($res['amount']) ? (float) $res['amount'] : null, $res['clientMobileNo'] ?? null, $meta);
        }

        return match ($status) {
            'Aborted', 'Cancelled' => GatewayResult::cancelled(meta: $meta),
            'Ready', 'InProgress', 'Pending', '' => GatewayResult::pending(null, $meta),
            default => GatewayResult::failed('Nagad: '.self::message($res, $status), $meta),
        };
    }

    /** @return array<string, mixed> */
    private function post(string $path, array $body, ?string $ip): array
    {
        try {
            $res = $this->http($ip)->post($this->base().$path, $body);
        } catch (Throwable) {
            throw new GatewayException('Nagad এর সাথে যোগাযোগ করা যায়নি');
        }
        $json = $res->json();
        if (! is_array($json)) {
            throw new GatewayException('Nagad থেকে বোঝার মতো উত্তর আসেনি (HTTP '.$res->status().')');
        }

        return $json;
    }

    private function http(?string $ip): PendingRequest
    {
        return Http::timeout(30)->connectTimeout(10)->acceptJson()->asJson()->withHeaders([
            'X-KM-Api-Version' => 'v-0.2.0',
            'X-KM-IP-V4' => $ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $ip : '127.0.0.1',
            'X-KM-Client-Type' => 'PC_WEB',
        ]);
    }

    private function encrypt(string $plain): string
    {
        $key = openssl_pkey_get_public(self::pem($this->nagadPublicKey, 'PUBLIC KEY'));
        if (! $key || ! openssl_public_encrypt($plain, $out, $key, OPENSSL_PKCS1_PADDING)) {
            throw new GatewayException('Nagad: Nagad এর public key ঠিক নেই');
        }

        return base64_encode($out);
    }

    private function sign(string $plain): string
    {
        $key = $this->privateKey();
        if (! openssl_sign($plain, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new GatewayException('Nagad: সই করা যায়নি, merchant private key দেখুন');
        }

        return base64_encode($signature);
    }

    private function decrypt(string $data): string
    {
        if (! openssl_private_decrypt((string) base64_decode($data, true), $out, $this->privateKey(), OPENSSL_PKCS1_PADDING)) {
            throw new GatewayException('Nagad: উত্তর খোলা যায়নি, merchant private key দেখুন');
        }

        return $out;
    }

    private function privateKey(): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_private(self::pem($this->merchantPrivateKey, 'PRIVATE KEY'))
            ?: openssl_pkey_get_private(self::pem($this->merchantPrivateKey, 'RSA PRIVATE KEY'));
        if (! $key) {
            throw new GatewayException('Nagad: merchant private key ঠিক নেই');
        }

        return $key;
    }

    /** Nagad key সাধারণত শুধু base64 লেখা দেয় — PEM বানিয়ে নেওয়া */
    public static function pem(string $key, string $type): string
    {
        $key = trim($key);
        if (str_contains($key, '-----BEGIN')) {
            return $key;
        }

        return "-----BEGIN {$type}-----\n".chunk_split(preg_replace('/\s+/', '', $key), 64, "\n")."-----END {$type}-----\n";
    }

    private function base(): string
    {
        return $this->sandbox ? self::SANDBOX : self::LIVE;
    }

    private static function message(array $res, string $default): string
    {
        $text = $res['message'] ?? $res['reason'] ?? null;

        return is_string($text) && $text !== '' ? mb_substr($text, 0, 200) : $default;
    }
}
