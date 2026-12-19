<?php

namespace App\Modules\Notification\Services;

use App\Modules\Core\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** সিস্টেম অ্যালার্ট Telegram এ। সেটিং: notification.telegram_bot_token (encrypted), notification.telegram_chat_id */
class Telegram
{
    public const GROUP = 'notification';

    public function configured(): bool
    {
        return Setting::get(self::GROUP, 'telegram_bot_token') && Setting::get(self::GROUP, 'telegram_chat_id');
    }

    /** অ্যালার্ট পাঠানোর সমস্যায় মূল কাজ থামে না। সেট করা না থাকলে বা না গেলে false। */
    public function alert(string $text): bool
    {
        if (! $this->configured()) {
            return false;
        }
        $token = Setting::get(self::GROUP, 'telegram_bot_token');
        $company = Setting::get('company', 'name') ?: config('app.name');
        try {
            $response = Http::timeout(15)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => Setting::get(self::GROUP, 'telegram_chat_id'),
                'text' => "⚠️ {$company}\n{$text}",
            ]);
            if ($response->successful()) {
                return true;
            }
            Log::warning('Telegram অ্যালার্ট যায়নি', ['status' => $response->status(), 'reason' => $response->json('description')]);
        } catch (Throwable $e) {
            Log::warning('Telegram অ্যালার্ট যায়নি: '.$e::class); // বার্তায় URL এর সাথে token থাকে, তাই লেখা হয় না
        }

        return false;
    }
}
