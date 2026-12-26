<?php

namespace App\Modules\Notification\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Notification\Jobs\SendOfficeMail;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** অফিসের ইমেইল (SMTP, settings group `mail`): অ্যালার্ট, দৈনিক সারাংশ ও ওয়েবসাইটের বার্তা */
class OfficeMail
{
    public const GROUP = 'mail';

    public const DEFAULTS = [
        'enabled' => false,
        'host' => null,
        'port' => 465,
        'encryption' => 'ssl', // ssl (465) / tls (587) / none
        'username' => null,
        'from_address' => null,
        'from_name' => null,
        'alert_to' => [],       // অফিসের যাদের কাছে যাবে
    ];

    public static function settings(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(Setting::group(self::GROUP), self::DEFAULTS));
    }

    public static function hasPassword(): bool
    {
        return Setting::get(self::GROUP, 'password') !== null;
    }

    /** ঠিকমতো বসানো ও চালু, আর পাঠানোর ঠিকানা আছে */
    public function configured(): bool
    {
        $s = self::settings();

        return $s['enabled'] && $s['host'] && $s['from_address'] && $s['alert_to'];
    }

    /** পাঠানোর সমস্যায় মূল কাজ থামে না; না গেলে false */
    public function toOffice(string $subject, string $text): bool
    {
        if (! $this->configured()) {
            return false;
        }
        try {
            $this->send(self::settings()['alert_to'], $subject, $text);

            return true;
        } catch (Throwable $e) {
            Log::warning('ইমেইল যায়নি: '.mb_substr($e->getMessage(), 0, 300));

            return false;
        }
    }

    public function queueToOffice(string $subject, string $text): void
    {
        if ($this->configured()) {
            SendOfficeMail::dispatch($subject, $text)->onQueue('notifications');
        }
    }

    /** @param list<string> $to  না গেলে exception */
    public function send(array $to, string $subject, string $text): void
    {
        $s = self::settings();
        config(['mail.mailers.office' => [
            'transport' => 'smtp', 'scheme' => $s['encryption'] === 'ssl' ? 'smtps' : 'smtp', 'host' => $s['host'], 'port' => (int) $s['port'],
            'username' => $s['username'], 'password' => Setting::get(self::GROUP, 'password'), 'timeout' => 15,
            'auto_tls' => $s['encryption'] !== 'none', 'require_tls' => $s['encryption'] === 'tls',
        ]]);
        Mail::purge('office');
        $name = $s['from_name'] ?: (Setting::get('company', 'name') ?: config('app.name'));
        Mail::mailer('office')->raw($text, fn (Message $m) => $m->from($s['from_address'], $name)->to($to)->subject($subject));
    }
}
