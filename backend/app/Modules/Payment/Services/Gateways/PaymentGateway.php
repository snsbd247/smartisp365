<?php

namespace App\Modules\Payment\Services\Gateways;

use App\Modules\Customer\Models\Customer;
use App\Modules\Payment\Models\GatewayTransaction;
use Illuminate\Http\Request;

/**
 * অনলাইন পেমেন্ট গেটওয়ে (architecture.md §৭খ)। নতুন গেটওয়ে = এই interface + GatewaySettings::GATEWAYS।
 * কোনো মেথড টাকা জমা করে না — ফল দেখে OnlinePaymentService::complete() জমা করে।
 */
interface PaymentGateway
{
    /**
     * টাকা নেওয়া শুরু: কাস্টমারকে যে পেজে পাঠাতে হবে তার URL। না পারলে GatewayException।
     *
     * @param  array{callback: string, ipn: string, test: string}  $urls
     */
    public function start(GatewayTransaction $trx, Customer $customer, array $urls): StartResult;

    /** কাস্টমার গেটওয়ে থেকে ফিরে এলে (বা IPN এলে) এই রিকোয়েস্ট দেখে ফল */
    public function callback(GatewayTransaction $trx, Request $request): GatewayResult;

    /** গেটওয়েকে জিজ্ঞেস করে এখনকার অবস্থা (callback না এলে পরে মেলানোর জন্য) */
    public function verify(GatewayTransaction $trx): GatewayResult;
}
