<?php

namespace App\Modules\Payment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Payment\Services\Gateways\BkashGateway;
use App\Modules\Payment\Services\Gateways\GatewayException;
use App\Modules\Payment\Services\Gateways\NagadGateway;
use App\Modules\Payment\Services\GatewaySettings;
use App\Modules\Payment\Services\OnlinePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** সেটিংস → পেমেন্ট গেটওয়ে: bKash, Nagad, SSLCommerz এর তথ্য (গোপনগুলো এনক্রিপ্টেড), টাকার সীমা, ইনবক্সের নিয়ম */
class GatewaySettingsController extends Controller
{
    use ApiResponse;

    public function show(Request $request): JsonResponse
    {
        $base = OnlinePaymentService::safeBase($request->query('base'), $request);

        return $this->ok([
            'settings' => GatewaySettings::all(),
            'secrets' => GatewaySettings::secretsSet(),
            'configured' => collect(GatewaySettings::GATEWAYS)->mapWithKeys(fn ($g) => [$g => GatewaySettings::configured($g)])->all(),
            'test_gateway' => GatewaySettings::testEnabled(),
            // গেটওয়ের প্যানেলে যা বসাতে হতে পারে
            'urls' => ['ipn' => "{$base}/api/v1/pay/ipn/sslcommerz", 'callback' => "{$base}/api/v1/pay/callback/", 'inbox' => "{$base}/api/v1/mfs/inbox"],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless($request->user()->seesWholeCompany(), 403);
        $text = ['nullable', 'string', 'max:200'];
        $data = $request->validate([
            'min_amount' => ['required', 'integer', 'between:1,1000'],
            'max_amount' => ['required', 'integer', 'between:100,500000', 'gt:min_amount'],
            'inbox_auto_approve' => ['required', 'boolean'],
            'bkash_enabled' => ['required', 'boolean'], 'bkash_sandbox' => ['required', 'boolean'],
            'bkash_username' => $text, 'bkash_app_key' => $text, 'bkash_password' => $text, 'bkash_app_secret' => $text,
            'nagad_enabled' => ['required', 'boolean'], 'nagad_sandbox' => ['required', 'boolean'],
            'nagad_merchant_id' => ['nullable', 'string', 'max:50'], 'nagad_merchant_number' => ['nullable', 'string', 'max:20'],
            'nagad_public_key' => ['nullable', 'string', 'max:5000'], 'nagad_private_key' => ['nullable', 'string', 'max:5000'],
            'sslcommerz_enabled' => ['required', 'boolean'], 'sslcommerz_sandbox' => ['required', 'boolean'],
            'sslcommerz_store_id' => $text, 'sslcommerz_store_password' => $text,
        ], ['max_amount.gt' => 'সর্বোচ্চ টাকা সর্বনিম্নের চেয়ে বেশি হতে হবে']);
        foreach (['nagad_public_key' => 'PUBLIC KEY', 'nagad_private_key' => 'PRIVATE KEY'] as $key => $type) {
            if (! empty($data[$key]) && ! self::validKey($data[$key], $type)) {
                return $this->fail('Key ঠিক নেই', 422, [$key => ['Key ঠিক নেই — Nagad এর দেওয়া পুরো key দিন']]);
            }
        }

        $before = GatewaySettings::all();
        Setting::withoutEvents(function () use ($data) {
            foreach (array_keys(GatewaySettings::DEFAULTS) as $key) {
                if (array_key_exists($key, $data)) {
                    Setting::put(GatewaySettings::GROUP, $key, $data[$key] ?? GatewaySettings::DEFAULTS[$key]);
                }
            }
            foreach (GatewaySettings::SECRETS as $key) {
                if (! empty($data[$key])) {
                    Setting::put(GatewaySettings::GROUP, $key, trim($data[$key]), encrypted: true);
                }
            }
        });
        // চালু করা গেটওয়ের সব ঘর আছে কি না (গোপনগুলো আগেই দেওয়া থাকলেও চলে)
        foreach (GatewaySettings::GATEWAYS as $gateway) {
            if ($data["{$gateway}_enabled"] && ! GatewaySettings::configured($gateway)) {
                Setting::put(GatewaySettings::GROUP, "{$gateway}_enabled", false);
                $label = GatewaySettings::LABELS[$gateway];

                return $this->fail("{$label} চালু করতে তার সব ঘর পূরণ করুন", 422, ["{$gateway}_enabled" => ["{$label} এর সব তথ্য দিন"]]);
            }
        }
        AuditLogger::log('settings_updated', null, $before, ['group' => GatewaySettings::GROUP] + GatewaySettings::all()
            + ['secrets_changed' => array_values(array_filter(GatewaySettings::SECRETS, fn ($key) => ! empty($data[$key])))]);

        return $this->ok(null, 'পেমেন্ট সেটিংস সংরক্ষণ হয়েছে');
    }

    /** bKash: টোকেন নেওয়া যায় কি না (অন্য গেটওয়েতে টাকা ছাড়া পরখের উপায় নেই) */
    public function test(string $gateway): JsonResponse
    {
        if ($gateway !== 'bkash') {
            return $this->fail('এই গেটওয়েতে আলাদা টেস্ট নেই — পোর্টাল থেকে ছোট একটা পেমেন্ট করে দেখুন', 409);
        }
        if (! GatewaySettings::configured('bkash')) {
            return $this->fail('আগে bKash এর সব তথ্য দিন', 422);
        }
        $driver = GatewaySettings::gateway('bkash');
        try {
            /** @var BkashGateway $driver */
            $driver->check();
        } catch (GatewayException $e) {
            return $this->fail($e->getMessage(), 422);
        }

        return $this->ok(null, 'bKash এ সংযোগ ঠিক আছে'.(GatewaySettings::sandbox('bkash') ? ' (স্যান্ডবক্স)' : ''));
    }

    private static function validKey(string $key, string $type): bool
    {
        if ($type === 'PUBLIC KEY') {
            return (bool) openssl_pkey_get_public(NagadGateway::pem($key, 'PUBLIC KEY'));
        }

        return (bool) (openssl_pkey_get_private(NagadGateway::pem($key, 'PRIVATE KEY')) ?: openssl_pkey_get_private(NagadGateway::pem($key, 'RSA PRIVATE KEY')));
    }
}
