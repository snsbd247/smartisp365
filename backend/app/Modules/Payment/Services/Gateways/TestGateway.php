<?php

namespace App\Modules\Payment\Services\Gateways;

use App\Modules\Customer\Models\Customer;
use App\Modules\Payment\Models\GatewayTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * টেস্ট গেটওয়ে: নিজের একটা পেজে "সফল / ব্যর্থ / বাতিল" বোতাম — আসল টাকা ছাড়া পুরো পথ পরখ করতে।
 * শুধু .env এ PAYMENT_TEST_GATEWAY=true থাকলে চলে (আসল সার্ভারে কখনো নয়)।
 */
final class TestGateway implements PaymentGateway
{
    public function start(GatewayTransaction $trx, Customer $customer, array $urls): StartResult
    {
        return new StartResult($urls['test'], 'TEST-'.$trx->ref, ['callback' => $urls['callback']]);
    }

    public function callback(GatewayTransaction $trx, Request $request): GatewayResult
    {
        return match ($request->query('status')) {
            'success' => GatewayResult::success('T'.strtoupper(Str::random(9)), $trx->amount, '01700000000'),
            'cancel' => GatewayResult::cancelled(),
            default => GatewayResult::failed('টেস্ট: ব্যর্থ বেছে নেওয়া হয়েছে'),
        };
    }

    public function verify(GatewayTransaction $trx): GatewayResult
    {
        return GatewayResult::pending('টেস্ট গেটওয়ে নিজে থেকে কিছু জানায় না');
    }
}
