<?php

namespace App\Modules\Notification\Services\Sms;

/**
 * WhatsApp Cloud API (Meta) — SMS এর বদলে WhatsApp এ একই বার্তা।
 * api_key = permanent access token, phone_id = WhatsApp Business নম্বরের ID।
 * টেমপ্লেটের নাম দেওয়া থাকলে approved টেমপ্লেট যায় (বার্তাটি প্রথম body প্যারামিটার হিসেবে),
 * না দিলে সাধারণ text — তখন গ্রাহকের শেষ বার্তার ২৪ ঘণ্টার ভিতরে হলেই পৌঁছায়।
 */
final class WhatsAppGateway extends HttpGateway
{
    public function __construct(string $apiKey, string $sender, private string $phoneId, private string $template = '', private string $lang = 'bn')
    {
        parent::__construct($apiKey, $sender);
    }

    public function name(): string
    {
        return 'whatsapp';
    }

    public function send(string $to, string $message): SmsResult
    {
        if (trim($this->phoneId) === '') {
            return SmsResult::fail('WhatsApp নম্বরের ID দেওয়া নেই');
        }
        $payload = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to];
        $payload += $this->template === ''
            ? ['type' => 'text', 'text' => ['preview_url' => false, 'body' => $message]]
            : ['type' => 'template', 'template' => [
                'name' => $this->template,
                'language' => ['code' => $this->lang],
                'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $message]]]],
            ]];
        $response = $this->call(fn () => $this->http()
            ->withToken($this->apiKey)
            ->post('https://graph.facebook.com/v21.0/'.rawurlencode($this->phoneId).'/messages', $payload));
        if (is_string($response)) {
            return SmsResult::fail($response);
        }
        $id = $response->json('messages.0.id');
        if ($response->successful() && $id) {
            return new SmsResult(true, (string) $id);
        }

        return SmsResult::fail($this->scrub(trim($response->status().' '.($response->json('error.message') ?: $response->body()))));
    }

    /** Cloud API তে ব্যালেন্স বলে কিছু নেই */
    public function balance(): ?string
    {
        return null;
    }
}
