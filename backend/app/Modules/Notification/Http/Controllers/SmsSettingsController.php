<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Notification\Models\SmsTemplate;
use App\Modules\Notification\Services\DailySummary;
use App\Modules\Notification\Services\SmsService;
use App\Modules\Notification\Services\SmsSettings;
use App\Modules\Notification\Services\Telegram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** সেটিংস → SMS: প্রোভাইডার, টেস্ট, ব্যালেন্স, অটো SMS ও টেমপ্লেট; Telegram এর দৈনিক সারাংশ */
class SmsSettingsController extends Controller
{
    use ApiResponse;

    public function show(Request $request): JsonResponse
    {
        return $this->ok([
            'settings' => SmsSettings::all(),
            // প্রোভাইডারের প্যানেলে বসানোর ডেলিভারি রিপোর্টের ঠিকানা
            'dlr_url' => rtrim($request->getSchemeAndHttpHost().$request->getBasePath(), '/').'/api/v1/sms/dlr/'.SmsSettings::dlrToken(),
            'has_key' => SmsSettings::apiKey() !== null,
            'drivers' => SmsSettings::DRIVERS,
            'live' => SmsSettings::live(),
            'summary' => DailySummary::settings(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        // সংখ্যা বা কমা দেওয়া তালিকা — দুটোই চলে
        $request->merge(['expiry_reminder_days' => (string) $request->input('expiry_reminder_days')]);
        $data = $request->validate([
            'driver' => ['required', Rule::in(SmsSettings::DRIVERS)],
            'api_key' => ['nullable', 'string', 'max:300'],
            'sender_id' => ['nullable', 'string', 'max:30'],
            'custom_url' => ['nullable', 'required_if:driver,custom', 'string', 'max:500', function ($attribute, $value, $fail) {
                // {api_key} {to} {message} {sender} বসানোর জায়গা বাদ দিয়ে বাকিটা সঠিক URL হতে হবে
                $probe = str_replace(['{api_key}', '{sender}', '{to}', '{message}'], 'x', (string) $value);
                if (! preg_match('#^https?://#i', $probe) || filter_var($probe, FILTER_VALIDATE_URL) === false) {
                    $fail('সঠিক URL দিন');
                }
            }],
            'custom_method' => ['nullable', 'in:GET,POST'],
            'custom_success' => ['nullable', 'string', 'max:100'],
            'whatsapp_phone_id' => ['nullable', 'required_if:driver,whatsapp', 'string', 'max:40'],
            'whatsapp_template' => ['nullable', 'string', 'max:80'],
            'whatsapp_lang' => ['nullable', 'string', 'max:10'],
            'expiry_reminder_days' => ['required', 'string', 'max:40', 'regex:/^\\s*\\d{1,2}\\s*(,\\s*\\d{1,2}\\s*)*$/'],
        ], ['custom_url.required_if' => 'API এর URL দিন', 'whatsapp_phone_id.required_if' => 'WhatsApp নম্বরের ID দিন']);
        if (in_array($data['driver'], ['bulksmsbd', 'smsnetbd', 'whatsapp'], true) && empty($data['api_key']) && SmsSettings::apiKey() === null) {
            return $this->fail('API key দিন', 422, ['api_key' => ['API key দিন']]);
        }
        $before = SmsSettings::all();
        // অন্য ঠিকানায় পুরনো API key যেন চলে না যায় (ইমেইলের সেটিংসেও একই নিয়ম)
        $host = fn (?string $url) => strtolower((string) parse_url((string) $url, PHP_URL_SCHEME).'://'.parse_url((string) $url, PHP_URL_HOST));
        if ($data['driver'] === 'custom' && empty($data['api_key']) && SmsSettings::apiKey() !== null
            && ($before['driver'] !== 'custom' || $host($data['custom_url']) !== $host($before['custom_url']))) {
            return $this->fail('API এর ঠিকানা বদলালে API key আবার দিন', 422, ['api_key' => ['API key আবার দিন']]);
        }
        Setting::withoutEvents(function () use ($data) {
            foreach (array_keys(SmsSettings::DEFAULTS) as $key) {
                if (array_key_exists($key, $data)) {
                    Setting::put(SmsSettings::GROUP, $key, $data[$key] ?? SmsSettings::DEFAULTS[$key]);
                }
            }
            if (! empty($data['api_key'])) {
                Setting::put(SmsSettings::GROUP, 'api_key', $data['api_key'], encrypted: true);
            }
        });
        AuditLogger::log('settings_updated', null, $before, ['group' => SmsSettings::GROUP] + SmsSettings::all() + ['key_changed' => ! empty($data['api_key'])]);

        return $this->ok(null, 'SMS সেটিংস সংরক্ষণ হয়েছে');
    }

    /** টেস্ট SMS — সাথে সাথে পাঠিয়ে ফল জানায় */
    public function test(Request $request, SmsService $sms): JsonResponse
    {
        $data = $request->validate(['to' => ['required', 'string', 'max:20'], 'body' => ['nullable', 'string', 'max:500']]);
        $body = trim($data['body'] ?? '') ?: SmsService::fill('{company}: এটি একটি টেস্ট SMS।', []);
        $log = $sms->send($data['to'], $body, [], now: true);
        if (! $log) {
            return $this->fail('মোবাইল নম্বর সঠিক নয়', 422, ['to' => ['মোবাইল নম্বর সঠিক নয়']]);
        }

        return match ($log->status) {
            'sent' => $this->ok(['status' => 'sent', 'message_id' => $log->provider_message_id], 'SMS পাঠানো হয়েছে'),
            'test' => $this->ok(['status' => 'test'], 'টেস্ট মোড: প্রোভাইডার বসানো নেই, তাই আসলে পাঠানো হয়নি'),
            default => $this->fail('SMS যায়নি: '.$log->error, 422),
        };
    }

    public function balance(): JsonResponse
    {
        if (! SmsSettings::live()) {
            return $this->fail('টেস্ট মোডে ব্যালেন্স নেই', 409);
        }
        $balance = SmsSettings::gateway()->balance();

        return $balance === null ? $this->fail('এই প্রোভাইডার থেকে ব্যালেন্স জানা যায়নি', 422) : $this->ok(['balance' => $balance]);
    }

    public function summary(Request $request, DailySummary $summary): JsonResponse
    {
        $data = $request->validate([
            'daily_summary' => ['required', 'boolean'],
            'daily_summary_time' => ['required', 'date_format:H:i'],
            'send_now' => ['sometimes', 'boolean'],
        ]);
        Setting::withoutEvents(function () use ($data) {
            Setting::put(Telegram::GROUP, 'daily_summary', (bool) $data['daily_summary']);
            Setting::put(Telegram::GROUP, 'daily_summary_time', $data['daily_summary_time']);
        });
        AuditLogger::log('settings_updated', null, [], ['group' => Telegram::GROUP] + array_intersect_key($data, DailySummary::DEFAULTS));
        if (! empty($data['send_now'])) {
            return $summary->send() ? $this->ok(null, 'সারাংশ Telegram এ পাঠানো হয়েছে') : $this->fail('যায়নি — আগে Telegram সেটিংস ঠিক করুন', 422);
        }

        return $this->ok(null, 'সংরক্ষণ হয়েছে');
    }

    // ── টেমপ্লেট ──────────────────────────────────────────

    public function templates(): JsonResponse
    {
        return $this->ok(SmsTemplate::orderByRaw('`key` IS NULL')->orderBy('id')->get()->map(fn (SmsTemplate $t) => [
            'id' => $t->id, 'key' => $t->key, 'name' => $t->name, 'body' => $t->body, 'is_active' => $t->is_active,
            'vars' => $t->key ? (SmsTemplate::KEYS[$t->key] ?? []) : SmsTemplate::BULK_VARS,
            'parts' => SmsService::parts(SmsService::fill($t->body, [])),
        ]));
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'body' => ['required', 'string', 'max:1000']]);
        $template = SmsTemplate::create($data + ['is_active' => true]);

        return $this->ok(['id' => $template->id], 'টেমপ্লেট যোগ হয়েছে', [], 201);
    }

    public function updateTemplate(Request $request, SmsTemplate $template): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'body' => ['sometimes', 'required', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if ($template->key === 'otp' && array_key_exists('is_active', $data) && ! $data['is_active']) {
            return $this->fail('OTP এর SMS বন্ধ করা যায় না', 422);
        }
        if ($template->key === 'otp' && isset($data['body']) && ! str_contains($data['body'], '{otp}')) {
            return $this->fail('OTP এর লেখায় {otp} রাখতে হবে', 422, ['body' => ['OTP এর লেখায় {otp} রাখতে হবে']]);
        }
        $template->update($data);

        return $this->ok(null, 'টেমপ্লেট সংরক্ষণ হয়েছে');
    }

    public function destroyTemplate(SmsTemplate $template): JsonResponse
    {
        if ($template->key) {
            return $this->fail('অটো SMS এর টেমপ্লেট মোছা যায় না, বন্ধ করা যায়', 409);
        }
        $template->delete();

        return $this->ok(null, 'টেমপ্লেট মুছে ফেলা হয়েছে');
    }
}
