<?php

namespace App\Modules\Notification\Services;

use App\Modules\Core\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PDOException;
use Throwable;

/**
 * Telegram এ বার্তা। সেটিং: notification.telegram_bot_token (encrypted), notification.telegram_chat_id।
 * একই তথ্যের এনক্রিপ্টেড কপি ফাইলেও থাকে, যাতে ডাটাবেস বন্ধ হলেও সেই খবর পাঠানো যায়।
 */
class Telegram
{
    public const GROUP = 'notification';

    public function configured(): bool
    {
        return $this->credentials() !== null;
    }

    /** পাঠানোর সমস্যায় মূল কাজ থামে না; সেট করা না থাকলে বা না গেলে false */
    public function send(string $text): bool
    {
        if (! $config = $this->credentials()) {
            return false;
        }

        return $this->api('sendMessage', ['chat_id' => $config['chat_id'], 'text' => $config['company']."\n\n".$text]) !== null;
    }

    /** বটের যে কোনো chat এ উত্তর (webhook এর জবাব) */
    public function reply(string $chatId, string $text): bool
    {
        return $this->api('sendMessage', ['chat_id' => $chatId, 'text' => $text]) !== null;
    }

    public function chatId(): ?string
    {
        return $this->credentials()['chat_id'] ?? null;
    }

    /** Bot API তে সরাসরি অনুরোধ; token না থাকলে বা না গেলে null */
    public function api(string $method, array $payload = []): ?array
    {
        if (! $config = $this->credentials()) {
            return null;
        }
        try {
            $response = Http::timeout(15)->post("https://api.telegram.org/bot{$config['token']}/{$method}", $payload);
            if ($response->successful()) {
                return (array) $response->json();
            }
            Log::warning('Telegram অনুরোধ যায়নি', ['method' => $method, 'status' => $response->status(), 'reason' => $response->json('description')]);
        } catch (Throwable $e) {
            Log::warning('Telegram অনুরোধ যায়নি: '.$e::class); // বার্তায় URL এর সাথে token থাকে, তাই লেখা হয় না
        }

        return null;
    }

    /** সেটিংস থেকে ফাইলের কপি মিলিয়ে নেয় (সেভ করার সময় ও প্রতিটি health:check এ) */
    public function syncFile(): void
    {
        $config = $this->fromSettings();
        if (! $config) {
            File::delete($this->file());
        } elseif ($config !== $this->fromFile()) {
            File::put($this->file(), Crypt::encryptString(json_encode($config)), true);
        }
    }

    /** @return ?array{token: string, chat_id: string, company: string} */
    private function credentials(): ?array
    {
        try {
            return $this->fromSettings();
        } catch (PDOException) {
            return $this->fromFile();
        }
    }

    private function fromSettings(): ?array
    {
        $token = Setting::get(self::GROUP, 'telegram_bot_token');
        $chatId = Setting::get(self::GROUP, 'telegram_chat_id');

        return $token && $chatId
            ? ['token' => $token, 'chat_id' => $chatId, 'company' => Setting::get('company', 'name') ?: config('app.name')]
            : null;
    }

    private function fromFile(): ?array
    {
        try {
            return json_decode(Crypt::decryptString(File::get($this->file())), true);
        } catch (Throwable) {
            return null;
        }
    }

    private function file(): string
    {
        return storage_path('app/telegram.enc');
    }
}
