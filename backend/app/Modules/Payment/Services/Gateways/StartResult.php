<?php

namespace App\Modules\Payment\Services\Gateways;

final class StartResult
{
    /** @param  array<string, mixed>  $meta */
    public function __construct(
        public readonly string $url,
        public readonly ?string $paymentId = null,
        public readonly array $meta = [],
    ) {}
}
