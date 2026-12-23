<?php

namespace App\Modules\Notification\Services\Sms;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** HTTP দিয়ে চলা প্রোভাইডারের সাধারণ অংশ: সময়সীমা, এরর থেকে API key মুছে ফেলা */
abstract class HttpGateway implements SmsGateway
{
    public function __construct(protected string $apiKey, protected string $sender) {}

    /** @param  callable(): Response  $call */
    protected function call(callable $call): Response|string
    {
        try {
            return $call();
        } catch (Throwable $e) {
            return $this->scrub($e->getMessage()); // Guzzle এর এররে পুরো URL (API key সহ) থাকে
        }
    }

    protected function scrub(string $text): string
    {
        $text = $this->apiKey !== '' ? str_replace([$this->apiKey, rawurlencode($this->apiKey), urlencode($this->apiKey)], '***', $text) : $text;

        return mb_substr(preg_replace('/\s+/', ' ', $text), 0, 480);
    }

    protected function http()
    {
        return Http::timeout(20)->connectTimeout(10)->acceptJson();
    }
}
