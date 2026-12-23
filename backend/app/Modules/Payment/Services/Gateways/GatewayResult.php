<?php

namespace App\Modules\Payment\Services\Gateways;

/** গেটওয়ের ফল: success = টাকা কাটা হয়েছে; pending = এখনো জানা যায়নি (পরে আবার যাচাই) */
final class GatewayResult
{
    /** @param  array<string, mixed>  $meta */
    public function __construct(
        public readonly string $status, // success / failed / cancelled / pending
        public readonly ?string $trxId = null,
        public readonly ?float $amount = null,
        public readonly ?string $payer = null,
        public readonly ?string $error = null,
        public readonly array $meta = [],
    ) {}

    public static function success(?string $trxId, ?float $amount, ?string $payer = null, array $meta = []): self
    {
        return new self('success', $trxId, $amount, $payer, null, $meta);
    }

    public static function failed(string $error, array $meta = []): self
    {
        return new self('failed', error: $error, meta: $meta);
    }

    public static function cancelled(string $error = 'কাস্টমার বাতিল করেছেন', array $meta = []): self
    {
        return new self('cancelled', error: $error, meta: $meta);
    }

    public static function pending(?string $error = null, array $meta = []): self
    {
        return new self('pending', error: $error, meta: $meta);
    }
}
