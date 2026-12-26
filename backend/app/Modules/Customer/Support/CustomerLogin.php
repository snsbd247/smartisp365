<?php

namespace App\Modules\Customer\Support;

use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;

/**
 * কাস্টমারের এক আইডি সব জায়গায়: পোর্টালে ও PPPoE তে আইডি = কাস্টমার আইডি, পাসওয়ার্ড = মোবাইল নম্বর।
 * পোর্টালে নিজের পাসওয়ার্ড না দেওয়া পর্যন্ত (`portal_password` null) মোবাইল নম্বরটাই পাসওয়ার্ড (Customer::portalPasswordIs)।
 */
final class CustomerLogin
{
    /** "123" লিখলেও 000123 মেলে; মোবাইল নম্বর আইডি হিসেবে চলে না (পাসওয়ার্ডও মোবাইল, তাই শুধু নম্বর জানলেই ঢোকা যেত) */
    public static function find(string $code): ?Customer
    {
        $code = trim($code);
        $codes = array_unique([$code, strtoupper($code), ctype_digit($code) && strlen($code) < 6 ? str_pad($code, 6, '0', STR_PAD_LEFT) : $code]);

        return Customer::whereIn('code', $codes)->first();
    }

    /** নতুন PPPoE/Hotspot কানেকশনে ফাঁকা রাখা ইউজারনেম ও পাসওয়ার্ড বসানো */
    public static function fillService(array $data, Customer $customer): array
    {
        if (in_array($data['connection_type'], ['pppoe', 'hotspot'], true)) {
            $data['username'] = ($data['username'] ?? null) ?: self::freeUsername($customer->code);
            $data['password'] = ($data['password'] ?? null) ?: $customer->mobile;
        }

        return $data;
    }

    /** 000123, পরের লাইনগুলো 000123-2, 000123-3 … */
    private static function freeUsername(string $code): string
    {
        $used = CustomerService::withoutGlobalScopes()->where('username', 'like', "{$code}%")->pluck('username')->map(strtolower(...))->all();
        for ($n = 1, $name = $code; in_array(strtolower($name), $used, true); $name = $code.'-'.++$n);

        return $name;
    }
}
