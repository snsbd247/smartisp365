<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Notification\Services\OfficeMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/** ইমেইল (SMTP) সেটিংস ও টেস্ট */
class MailController extends Controller
{
    use ApiResponse;

    public function show(): JsonResponse
    {
        return $this->ok(OfficeMail::settings() + ['has_password' => OfficeMail::hasPassword()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'host' => ['required_if:enabled,true', 'nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'], 'encryption' => ['required', 'in:ssl,tls,none'],
            'username' => ['nullable', 'string', 'max:200'], 'password' => ['nullable', 'string', 'max:300'],
            'from_address' => ['required_if:enabled,true', 'nullable', 'email', 'max:150'], 'from_name' => ['nullable', 'string', 'max:100'],
            'alert_to' => ['array', 'max:10'], 'alert_to.*' => ['email', 'max:150'],
        ], ['host.*' => 'SMTP সার্ভারের নাম দিন (যেমন smtp.gmail.com)', 'from_address.*' => 'যে ইমেইল থেকে যাবে সেটা দিন', 'alert_to.*' => 'ইমেইল ঠিকানা সঠিক নয়']);
        $password = $data['password'] ?? null;
        unset($data['password']);
        $current = OfficeMail::settings();
        // অন্য সার্ভারে পুরনো পাসওয়ার্ড যেন চলে না যায়
        if (! $password && OfficeMail::hasPassword() && ($data['host'] !== $current['host'] || $data['username'] !== $current['username'])) {
            return $this->fail('সার্ভার বা ইউজারনেম বদলালে পাসওয়ার্ড আবার দিন', 422, ['password' => ['পাসওয়ার্ড আবার দিন']]);
        }
        Setting::withoutEvents(function () use ($data, $password) {
            foreach ($data as $key => $value) {
                Setting::put(OfficeMail::GROUP, $key, $value);
            }
            if ($password) {
                Setting::put(OfficeMail::GROUP, 'password', $password, encrypted: true);
            }
        });
        AuditLogger::log('settings_updated', null, ['group' => OfficeMail::GROUP] + $current, ['group' => OfficeMail::GROUP, 'password_changed' => (bool) $password] + $data);

        return $this->ok(null, 'ইমেইল সেটিংস সংরক্ষণ হয়েছে');
    }

    public function test(Request $request, OfficeMail $mail): JsonResponse
    {
        $to = $request->validate(['to' => ['required', 'email']], ['to.*' => 'ইমেইল ঠিকানা দিন'])['to'];
        $s = OfficeMail::settings();
        if (! $s['host'] || ! $s['from_address']) {
            return $this->fail('আগে SMTP সার্ভার ও ইমেইল দিয়ে সংরক্ষণ করুন');
        }
        try {
            $mail->send([$to], 'টেস্ট ইমেইল', 'এটি একটি টেস্ট ইমেইল। সেটিংস ঠিক আছে।');
        } catch (Throwable $e) {
            return $this->fail('ইমেইল যায়নি: '.mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 250));
        }

        return $this->ok(null, "{$to} ঠিকানায় টেস্ট ইমেইল পাঠানো হয়েছে");
    }
}
