<?php

namespace App\Modules\Notification\Services\Sms;

/**
 * যেকোনো সাধারণ HTTP API: URL এ {api_key} {sender} {to} {message} বসানো থাকে।
 * GET = সেই URL এ যায়; POST = URL এর query অংশ form হিসেবে যায়।
 * সফল = HTTP 2xx এবং (দেওয়া থাকলে) উত্তরে নির্দিষ্ট লেখা।
 */
final class CustomGateway extends HttpGateway
{
    public function __construct(string $apiKey, string $sender, private string $url, private string $method, private string $success)
    {
        parent::__construct($apiKey, $sender);
    }

    public function name(): string
    {
        return 'custom';
    }

    public function send(string $to, string $message): SmsResult
    {
        if (! preg_match('#^https?://#i', $this->url)) {
            return SmsResult::fail('API URL বসানো নেই');
        }
        $values = ['{api_key}' => $this->apiKey, '{sender}' => $this->sender, '{to}' => $to, '{message}' => $message];
        if (strtoupper($this->method) === 'POST') {
            [$base, $query] = array_pad(explode('?', $this->url, 2), 2, '');
            parse_str($query, $fields);
            $fields = array_map(fn ($v) => is_string($v) ? strtr($v, $values) : $v, $fields);
            $response = $this->call(fn () => $this->http()->asForm()->post($base, $fields));
        } else {
            $url = strtr($this->url, array_map('rawurlencode', $values));
            $response = $this->call(fn () => $this->http()->get($url));
        }
        if (is_string($response)) {
            return SmsResult::fail($response);
        }
        $body = $response->body();
        if ($response->successful() && ($this->success === '' || str_contains($body, $this->success))) {
            return new SmsResult(true, null);
        }

        return SmsResult::fail($this->scrub($response->status().' '.$body));
    }

    public function balance(): ?string
    {
        return null;
    }
}
