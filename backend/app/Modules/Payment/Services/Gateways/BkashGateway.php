<?php

namespace App\Modules\Payment\Services\Gateways;

use App\Modules\Customer\Models\Customer;
use App\Modules\Payment\Models\GatewayTransaction;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * bKash Tokenized Checkout (v1.2.0-beta): grant token → create → কাস্টমার PIN দেন → callback → execute।
 * callback না এলে payment/status দিয়ে মেলানো হয়।
 */
final class BkashGateway implements PaymentGateway
{
    public const SANDBOX = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

    public const LIVE = 'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout';

    public function __construct(
        private bool $sandbox,
        private string $username,
        private string $password,
        private string $appKey,
        private string $appSecret,
    ) {}

    public function start(GatewayTransaction $trx, Customer $customer, array $urls): StartResult
    {
        $res = $this->api('create', [
            'mode' => '0011',
            'payerReference' => $customer->code,
            'callbackURL' => $urls['callback'],
            'amount' => number_format($trx->amount, 2, '.', ''),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $trx->ref,
        ]);
        if (($res['statusCode'] ?? null) !== '0000' || empty($res['bkashURL']) || empty($res['paymentID'])) {
            throw new GatewayException('bKash: '.self::message($res, 'পেমেন্ট শুরু করা যায়নি'));
        }

        return new StartResult($res['bkashURL'], $res['paymentID']);
    }

    public function callback(GatewayTransaction $trx, Request $request): GatewayResult
    {
        if ($request->query('paymentID') !== $trx->gateway_payment_id) {
            return GatewayResult::failed('bKash: paymentID মেলেনি');
        }

        return match ($request->query('status')) {
            'success' => $this->execute($trx),
            'cancel' => GatewayResult::cancelled(),
            default => GatewayResult::failed('bKash: পেমেন্ট হয়নি'),
        };
    }

    public function verify(GatewayTransaction $trx): GatewayResult
    {
        if (! $trx->gateway_payment_id) {
            return GatewayResult::failed('bKash এ পেমেন্ট শুরুই হয়নি');
        }
        try {
            $res = $this->api('payment/status', ['paymentID' => $trx->gateway_payment_id]);
        } catch (GatewayException $e) {
            return GatewayResult::pending($e->getMessage());
        }

        return $this->result($res, $trx);
    }

    /** কাস্টমার PIN দেওয়ার পর টাকা কাটা; উত্তর না এলে status দিয়ে জানা */
    private function execute(GatewayTransaction $trx): GatewayResult
    {
        try {
            $res = $this->api('execute', ['paymentID' => $trx->gateway_payment_id]);
        } catch (GatewayException) {
            return $this->verify($trx);
        }
        if (($res['transactionStatus'] ?? null) === 'Completed') {
            return $this->result($res, $trx);
        }

        // আগেই execute হয়ে গেছে বা অন্য কোনো অবস্থা — bKash এর কাছে জিজ্ঞেস করে নিশ্চিত হওয়া
        $status = $this->verify($trx);

        return $status->status === 'pending' ? GatewayResult::failed('bKash: '.self::message($res, 'পেমেন্ট হয়নি')) : $status;
    }

    private function result(array $res, GatewayTransaction $trx): GatewayResult
    {
        $status = $res['transactionStatus'] ?? null;
        $meta = array_filter(['transactionStatus' => $status, 'statusCode' => $res['statusCode'] ?? null]);
        if ($status === 'Completed' && ! empty($res['trxID'])) {
            if (isset($res['merchantInvoiceNumber']) && $res['merchantInvoiceNumber'] !== $trx->ref) {
                return GatewayResult::failed('bKash: ইনভয়েস নম্বর মেলেনি', $meta);
            }

            return GatewayResult::success($res['trxID'], isset($res['amount']) ? (float) $res['amount'] : null, $res['customerMsisdn'] ?? null, $meta);
        }
        if (in_array($status, ['Initiated', 'Authorized', 'Pending'], true)) {
            return GatewayResult::pending(null, $meta);
        }

        return GatewayResult::failed('bKash: '.self::message($res, $status ?: 'পেমেন্ট হয়নি'), $meta);
    }

    /** @return array<string, mixed> */
    private function api(string $path, array $body): array
    {
        $token = $this->token();
        try {
            $res = $this->http()->withHeaders(['Authorization' => $token, 'X-APP-Key' => $this->appKey])->post(($this->sandbox ? self::SANDBOX : self::LIVE).'/'.$path, $body);
        } catch (Throwable) {
            throw new GatewayException('bKash এর সাথে যোগাযোগ করা যায়নি');
        }
        if ($res->status() === 401) {
            Cache::forget($this->tokenKey()); // টোকেনের মেয়াদ শেষ — পরের বার নতুন নেবে
        }
        $json = $res->json();
        if (! is_array($json)) {
            throw new GatewayException('bKash থেকে বোঝার মতো উত্তর আসেনি (HTTP '.$res->status().')');
        }

        return $json;
    }

    /** id_token ১ ঘণ্টা চলে — ৫০ মিনিট রেখে দেওয়া হয় */
    private function token(): string
    {
        return Cache::remember($this->tokenKey(), 3000, function () {
            try {
                $res = $this->http()->withHeaders(['username' => $this->username, 'password' => $this->password])
                    ->post(($this->sandbox ? self::SANDBOX : self::LIVE).'/token/grant', ['app_key' => $this->appKey, 'app_secret' => $this->appSecret]);
            } catch (Throwable) {
                throw new GatewayException('bKash এর সাথে যোগাযোগ করা যায়নি');
            }
            $token = $res->json('id_token');
            if (! $res->successful() || ! is_string($token) || $token === '') {
                throw new GatewayException('bKash: '.self::message((array) $res->json(), 'লগিন হয়নি, username/password/app key দেখুন'));
            }

            return $token;
        });
    }

    /** সেটিংসের "টেস্ট" বোতাম: টোকেন নেওয়া যায় কি না */
    public function check(): void
    {
        Cache::forget($this->tokenKey());
        $this->token();
    }

    private function tokenKey(): string
    {
        return 'payment.bkash.token.'.md5(($this->sandbox ? 's' : 'l').$this->username.$this->appKey);
    }

    private function http(): PendingRequest
    {
        return Http::timeout(30)->connectTimeout(10)->acceptJson()->asJson();
    }

    private static function message(array $res, string $default): string
    {
        $text = $res['statusMessage'] ?? $res['errorMessage'] ?? $res['msg'] ?? $res['message'] ?? null;

        return is_string($text) && $text !== '' ? mb_substr($text, 0, 200) : $default;
    }
}
