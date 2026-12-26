<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Customer\Models\Customer;
use App\Modules\Notification\Models\SmsTemplate;
use App\Modules\Notification\Services\CustomerNotifier;
use App\Modules\Notification\Services\SmsService;

/**
 * লগিন ছাড়া একটা বিল বা রসিদ দেখার লিংক: /b/{token}
 * টোকেন = ধরন ও আইডি + APP_KEY দিয়ে করা সই, তাই আইডি বদলে অন্যের বিল দেখা যায় না, আর ডাটাবেসে আলাদা কিছু রাখতেও হয় না।
 */
final class BillLink
{
    public static function token(Invoice|Payment $doc): string
    {
        $head = ($doc instanceof Invoice ? 'i' : 'p').base_convert((string) $doc->id, 10, 36);

        return $head.'-'.self::sign($head);
    }

    public static function url(Invoice|Payment $doc): string
    {
        return url('/b/'.self::token($doc));
    }

    public static function find(string $token): Invoice|Payment|null
    {
        if (! preg_match('/^(([ip])([0-9a-z]{1,12}))-([A-Za-z0-9_-]{16})$/', $token, $m) || ! hash_equals(self::sign($m[1]), $m[4])) {
            return null;
        }

        return ($m[2] === 'i' ? Invoice::class : Payment::class)::withoutGlobalScopes()->find((int) base_convert($m[3], 36, 10));
    }

    /** SMS বা WhatsApp এর লেখা (সেটিংস → SMS এ বদলানো যায়) */
    public static function text(Invoice|Payment $doc, Customer $customer): string
    {
        $bill = $doc instanceof Invoice;
        $body = SmsTemplate::where('key', $bill ? 'bill_link' : 'receipt_link')->value('body') ?? '{name}: {link} - {company}';

        return SmsService::fill($body, [
            'name' => $customer->name, 'code' => $customer->code, 'link' => self::url($doc),
            'amount' => CustomerNotifier::money($bill ? $doc->total : $doc->amount),
            'due' => CustomerNotifier::money($bill ? $doc->due : max(0, (float) $customer->balance)),
        ] + ($bill ? ['invoice' => $doc->number] : ['receipt' => $doc->receipt_no]));
    }

    private static function sign(string $head): string
    {
        return substr(strtr(base64_encode(hash_hmac('sha256', "bill-link:{$head}", (string) config('app.key'), true)), '+/', '-_'), 0, 16);
    }
}
