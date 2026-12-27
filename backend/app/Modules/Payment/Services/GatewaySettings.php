<?php

namespace App\Modules\Payment\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Payment\Services\Gateways\BkashGateway;
use App\Modules\Payment\Services\Gateways\GatewayException;
use App\Modules\Payment\Services\Gateways\NagadGateway;
use App\Modules\Payment\Services\Gateways\PaymentGateway;
use App\Modules\Payment\Services\Gateways\SslCommerzGateway;
use App\Modules\Payment\Services\Gateways\TestGateway;

/**
 * সেটিংস → পেমেন্ট গেটওয়ে (settings group `payment`)। গোপন ঘর এনক্রিপ্ট করে রাখা হয়, API তে যায় না।
 * টেস্ট গেটওয়ে শুধু .env এ PAYMENT_TEST_GATEWAY=true হলে (config services.payment.test_gateway)।
 */
final class GatewaySettings
{
    public const GROUP = 'payment';

    public const GATEWAYS = ['bkash', 'nagad', 'sslcommerz'];

    public const LABELS = ['bkash' => 'bKash', 'nagad' => 'Nagad', 'sslcommerz' => 'কার্ড / অন্যান্য (SSLCommerz)', 'test' => 'টেস্ট পেমেন্ট'];

    public const DEFAULTS = [
        'min_amount' => 10,
        'max_amount' => 50000,
        'inbox_auto_approve' => false, // পার্সোনাল ইনবক্সে Ref এ কাস্টমার আইডি মিললে নিজে অনুমোদন
        'bkash_enabled' => false, 'bkash_sandbox' => true, 'bkash_username' => '', 'bkash_app_key' => '',
        'nagad_enabled' => false, 'nagad_sandbox' => true, 'nagad_merchant_id' => '', 'nagad_merchant_number' => '', 'nagad_public_key' => '',
        'sslcommerz_enabled' => false, 'sslcommerz_sandbox' => true, 'sslcommerz_store_id' => '',
    ];

    /** কোন গেটওয়ের কোন ঘর না থাকলে চালু করা যায় না (গোপনগুলো সহ) */
    public const REQUIRED = [
        'bkash' => ['bkash_username', 'bkash_app_key', 'bkash_password', 'bkash_app_secret'],
        'nagad' => ['nagad_merchant_id', 'nagad_public_key', 'nagad_private_key'],
        'sslcommerz' => ['sslcommerz_store_id', 'sslcommerz_store_password'],
    ];

    public const SECRETS = ['bkash_password', 'bkash_app_secret', 'nagad_private_key', 'sslcommerz_store_password'];

    public static function all(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(Setting::group(self::GROUP), self::DEFAULTS));
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    public static function secret(string $key): string
    {
        return (string) Setting::get(self::GROUP, $key);
    }

    /** @return array<string, bool> কোন গোপন ঘর দেওয়া আছে */
    public static function secretsSet(): array
    {
        return collect(self::SECRETS)->mapWithKeys(fn ($key) => [$key => self::secret($key) !== ''])->all();
    }

    public static function testEnabled(): bool
    {
        return (bool) config('services.payment.test_gateway');
    }

    public static function configured(string $gateway): bool
    {
        $settings = self::all();
        foreach (self::REQUIRED[$gateway] ?? [] as $key) {
            $value = in_array($key, self::SECRETS, true) ? self::secret($key) : (string) ($settings[$key] ?? '');
            if (trim($value) === '') {
                return false;
            }
        }

        return isset(self::REQUIRED[$gateway]);
    }

    /**
     * কাস্টমারকে দেখানোর মতো চালু গেটওয়ে।
     *
     * @return list<array{name: string, label: string, sandbox: bool}>
     */
    public static function available(): array
    {
        $settings = self::all();
        $list = [];
        foreach (self::GATEWAYS as $name) {
            // লাইভে স্যান্ডবক্স দেখানো হয় না: নকল টাকায় আসল বিল শোধ হয়ে যেত
            if ($settings["{$name}_enabled"] && self::configured($name) && ! ($settings["{$name}_sandbox"] && app()->isProduction())) {
                $list[] = ['name' => $name, 'label' => self::LABELS[$name], 'sandbox' => (bool) $settings["{$name}_sandbox"]];
            }
        }
        if (self::testEnabled()) {
            $list[] = ['name' => 'test', 'label' => self::LABELS['test'], 'sandbox' => true];
        }

        return $list;
    }

    public static function sandbox(string $gateway): bool
    {
        return $gateway === 'test' || (bool) (self::all()["{$gateway}_sandbox"] ?? true);
    }

    /** $sandbox = লেনদেন যে মোডে শুরু হয়েছিল (মাঝে সেটিংস বদলালেও সেখানেই যাচাই) */
    public static function gateway(string $name, ?bool $sandbox = null): PaymentGateway
    {
        $s = self::all();
        $sandbox ??= self::sandbox($name);

        return match ($name) {
            'bkash' => new BkashGateway($sandbox, $s['bkash_username'], self::secret('bkash_password'), $s['bkash_app_key'], self::secret('bkash_app_secret')),
            'nagad' => new NagadGateway($sandbox, $s['nagad_merchant_id'], $s['nagad_merchant_number'], $s['nagad_public_key'], self::secret('nagad_private_key')),
            'sslcommerz' => new SslCommerzGateway($sandbox, $s['sslcommerz_store_id'], self::secret('sslcommerz_store_password')),
            'test' => self::testEnabled() ? new TestGateway : throw new GatewayException('টেস্ট গেটওয়ে বন্ধ'),
            default => throw new GatewayException('অজানা গেটওয়ে'),
        };
    }
}
