<?php

namespace App\Modules\Notification\Services\Sms;

/** BulkSMSBD (bulksmsbd.net) — response_code 202 = জমা হয়েছে */
final class BulkSmsBdGateway extends HttpGateway
{
    public function name(): string
    {
        return 'bulksmsbd';
    }

    public function send(string $to, string $message): SmsResult
    {
        $response = $this->call(fn () => $this->http()->get('https://bulksmsbd.net/api/smsapi', [
            'api_key' => $this->apiKey, 'type' => 'text', 'number' => $to, 'senderid' => $this->sender, 'message' => $message,
        ]));
        if (is_string($response)) {
            return SmsResult::fail($response);
        }
        if ((int) $response->json('response_code') === 202) {
            return new SmsResult(true, (string) ($response->json('message_id') ?? ''));
        }

        return SmsResult::fail($this->scrub(trim(($response->json('response_code') ?? $response->status()).' '.($response->json('error_message') ?: $response->body()))));
    }

    public function balance(): ?string
    {
        $response = $this->call(fn () => $this->http()->get('https://bulksmsbd.net/api/getBalanceApi', ['api_key' => $this->apiKey]));

        return is_string($response) ? null : (isset($response->json()['balance']) ? (string) $response->json('balance') : null);
    }
}
