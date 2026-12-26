<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Notification\Services\AlertCenter;
use App\Modules\Notification\Services\DailySummary;
use App\Modules\Notification\Services\Telegram;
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

    public function test(Telegram $telegram): JsonResponse
    {
        return $telegram->send('এটি একটি টেস্ট বার্তা। অ্যালার্ট ঠিকমতো কাজ করছে।')
            ? $this->ok(null, 'টেস্ট বার্তা পাঠানো হয়েছে')
            : $this->fail('বার্তা যায়নি। token ও Chat ID ঠিক আছে কি না, আর বটকে একবার মেসেজ দিয়েছেন কি না দেখুন।', 422);
    }
}
