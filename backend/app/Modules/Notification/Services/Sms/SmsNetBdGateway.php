<?php

namespace App\Modules\Notification\Services\Sms;

/** sms.net.bd (Alpha SMS) — error 0 = জমা হয়েছে */
final class SmsNetBdGateway extends HttpGateway
{
    public function name(): string
    {
        return 'smsnetbd';
    }

    public function send(string $to, string $message): SmsResult
    {
        $form = ['api_key' => $this->apiKey, 'msg' => $message, 'to' => $to] + ($this->sender !== '' ? ['sender_id' => $this->sender] : []);
        $response = $this->call(fn () => $this->http()->asForm()->post('https://api.sms.net.bd/sendsms', $form));
        if (is_string($response)) {
            return SmsResult::fail($response);
        }
        if ($response->successful() && (string) $response->json('error') === '0') {
            return new SmsResult(true, (string) ($response->json('data.request_id') ?? ''));
        }

        return SmsResult::fail($this->scrub(trim(($response->json('error') ?? $response->status()).' '.($response->json('msg') ?: $response->body()))));
    }

    public function balance(): ?string
    {
        $response = $this->call(fn () => $this->http()->get('https://api.sms.net.bd/user/balance/', ['api_key' => $this->apiKey]));

        return is_string($response) ? null : (($b = $response->json('data.balance')) !== null ? (string) $b : null);
    }
}
