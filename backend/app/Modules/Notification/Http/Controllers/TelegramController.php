<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Notification\Services\AlertCenter;
use App\Modules\Notification\Services\AlertEscalation;
use App\Modules\Notification\Services\DailySummary;
use App\Modules\Notification\Services\Telegram;
use App\Modules\Notification\Services\TelegramBot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Telegram অ্যালার্টের সেটিংস */
class TelegramController extends Controller
{
    use ApiResponse;

    public function show(Telegram $telegram): JsonResponse
    {
        return $this->ok([
            'configured' => $telegram->configured(),
            'chat_id' => Setting::get(Telegram::GROUP, 'telegram_chat_id'),
            'summary' => DailySummary::settings(), // রাতের দৈনিক সারাংশ
            'events' => array_keys(AlertCenter::EVENTS), 'muted' => AlertCenter::muted(),
            'escalation' => AlertEscalation::settings(), // অনেকক্ষণ খোলা গুরুতর অ্যালার্টে SMS
            'webhook' => TelegramBot::secret() !== null, // Telegram এ লেখা কমান্ডের উত্তর
            'extra_chats' => Setting::get(Telegram::GROUP, TelegramBot::EXTRA) ?: '',
        ]);
    }

    public function update(Request $request, Telegram $telegram): JsonResponse
    {
        $saved = Setting::get(Telegram::GROUP, 'telegram_bot_token') !== null;
        $data = $request->validate([
            'bot_token' => [$saved ? 'nullable' : 'required', 'string', 'regex:/^\d+:[A-Za-z0-9_-]{20,}$/'],
            'chat_id' => ['required', 'string', 'regex:/^(-?\d+|@\w+)$/'],
        ], [
            'bot_token.required' => 'Bot token দিন', 'bot_token.regex' => 'Bot token সঠিক নয়',
            'chat_id.required' => 'Chat ID দিন', 'chat_id.regex' => 'Chat ID সঠিক নয়',
        ]);

        Setting::withoutEvents(function () use ($data) {
            Setting::put(Telegram::GROUP, 'telegram_chat_id', $data['chat_id']);
            if (! empty($data['bot_token'])) {
                Setting::put(Telegram::GROUP, 'telegram_bot_token', $data['bot_token'], encrypted: true);
            }
        });
        $telegram->syncFile();
        AuditLogger::log('settings_updated', null, [], [
            'group' => Telegram::GROUP, 'telegram_chat_id' => $data['chat_id'], 'token_changed' => ! empty($data['bot_token']),
        ]);

        return $this->ok(null, 'Telegram সেটিংস সংরক্ষণ হয়েছে');
    }

    /** কোন ধরনের খবর Telegram ও ইমেইলে যাবে */
    public function events(Request $request): JsonResponse
    {
        $muted = $request->validate(['muted' => ['present', 'array'], 'muted.*' => ['string', 'distinct', Rule::in(array_keys(AlertCenter::EVENTS))]])['muted'];
        $old = AlertCenter::muted();
        Setting::withoutEvents(fn () => Setting::put(Telegram::GROUP, AlertCenter::MUTED, $muted));
        AuditLogger::log('settings_updated', null, [AlertCenter::MUTED => $old], ['group' => Telegram::GROUP, AlertCenter::MUTED => $muted]);

        return $this->ok(['muted' => AlertCenter::muted()], 'সংরক্ষণ হয়েছে');
    }

    /** গুরুতর অ্যালার্ট কতক্ষণ খোলা থাকলে কাদের SMS যাবে */
    public function escalation(Request $request): JsonResponse
    {
        $data = $request->validate([
            'escalate_minutes' => ['required', 'integer', 'between:0,240'],
            'escalate_mobiles' => ['nullable', 'string', 'max:200'],
        ]);
        $old = AlertEscalation::settings();
        Setting::withoutEvents(function () use ($data) {
            Setting::put(AlertEscalation::GROUP, 'escalate_minutes', (int) $data['escalate_minutes']);
            Setting::put(AlertEscalation::GROUP, 'escalate_mobiles', trim((string) ($data['escalate_mobiles'] ?? '')));
        });
        AuditLogger::log('settings_updated', null, $old, ['group' => AlertEscalation::GROUP] + AlertEscalation::settings());

        return $this->ok(['escalation' => AlertEscalation::settings(), 'mobiles' => AlertEscalation::mobiles()], 'সংরক্ষণ হয়েছে');
    }

    /** Telegram এ লেখা কমান্ডের উত্তর চালু বা বন্ধ */
    public function webhook(Request $request, TelegramBot $bot): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'extra_chats' => ['nullable', 'string', 'max:200', 'regex:/^[\s,]*-?\d+([\s,]+-?\d+)*[\s,]*$/'],
        ], ['extra_chats.regex' => 'Chat ID সঠিক নয়']);

        Setting::withoutEvents(fn () => Setting::put(Telegram::GROUP, TelegramBot::EXTRA, trim((string) ($data['extra_chats'] ?? ''))));
        if (! $data['enabled']) {
            $bot->disable();
            AuditLogger::log('settings_updated', null, [], ['group' => Telegram::GROUP, 'telegram_webhook' => false]);

            return $this->ok(['webhook' => false], 'Telegram কমান্ড বন্ধ হয়েছে');
        }
        if (! $bot->enable()) {
            return $this->fail('Telegram এ webhook বসানো যায়নি। bot token ও সাইটের ঠিকানা (https) ঠিক আছে কি না দেখুন।', 422);
        }
        AuditLogger::log('settings_updated', null, [], ['group' => Telegram::GROUP, 'telegram_webhook' => true]);

        return $this->ok(['webhook' => true], 'Telegram কমান্ড চালু হয়েছে');
    }

    public function test(Telegram $telegram): JsonResponse
    {
        return $telegram->send('এটি একটি টেস্ট বার্তা। অ্যালার্ট ঠিকমতো কাজ করছে।')
            ? $this->ok(null, 'টেস্ট বার্তা পাঠানো হয়েছে')
            : $this->fail('বার্তা যায়নি। token ও Chat ID ঠিক আছে কি না, আর বটকে একবার মেসেজ দিয়েছেন কি না দেখুন।', 422);
    }
}
