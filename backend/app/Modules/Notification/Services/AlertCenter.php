<?php

namespace App\Modules\Notification\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Notification\Models\Alert;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * সব অ্যালার্টের এক জায়গা: raise() → resolve() → flush() (Telegram ও ইমেইল)।
 * একই key এর সমস্যা চলতে থাকলে নতুন অ্যালার্ট হয় না। বার্তা না গেলে (নেট নেই) পরের flush এ আবার চেষ্টা।
 */
class AlertCenter
{
    /** কোন খবর Telegram ও ইমেইলে যাবে তা এই ভাগ ধরে বাছা যায়; তালিকার বাইরের ধরন সবসময় যায় */
    public const EVENTS = [
        'server' => ['server_down', 'database', 'web', 'cpu', 'memory', 'disk', 'connections', 'clock', 'queue', 'failed_jobs'],
        'internet' => ['internet'],
        'backup' => ['backup', 'backup_failed', 'backup_upload', 'restore_test'],
        'billing' => ['billing', 'accounts', 'online_payment'],
        'router' => ['router_offline', 'radius_down'],
        'olt' => ['device_offline', 'port_down', 'pon_down', 'onu_reboot_failed', 'onu_command_failed'],
        'signal' => ['onu_low_signal'],
        'ticket' => ['ticket'],
        'inventory' => ['inventory'],
        'btrc' => ['btrc_log'],
    ];

    /** settings group `notification`: যে ভাগগুলোর খবর পাঠানো বন্ধ */
    public const MUTED = 'muted_alerts';

    private const REMIND_HOURS = 24;

    private const PER_MESSAGE = 15; // Telegram এর এক বার্তায় ৪০৯৬ অক্ষর

    public function __construct(private Telegram $telegram, private OfficeMail $mail) {}

    public function raise(string $key, string $type, string $severity, string $message): Alert
    {
        $alert = Alert::active()->where('key', $key)->first();
        $fields = ['severity' => $severity, 'message' => mb_substr($message, 0, 1000), 'last_seen_at' => now()];
        if (! $alert) {
            return Alert::create($fields + ['key' => $key, 'type' => $type, 'status' => 'open', 'opened_at' => now()]);
        }
        if ($severity === Alert::CRITICAL && $alert->severity === Alert::WARNING) {
            $fields += ['notified_at' => null, 'status' => 'open']; // আরও খারাপ হয়েছে, আবার জানাতে হবে
        }
        $alert->update($fields);

        return $alert;
    }

    public function resolve(string $key): void
    {
        Alert::active()->where('key', $key)->update(['status' => 'resolved', 'resolved_at' => now()]);
    }

    public function isActive(string $key): bool
    {
        return Alert::active()->where('key', $key)->exists();
    }

    /** যা ঘটার সময় লেখা যায়নি (সার্ভার বা ডাটাবেস বন্ধ ছিল), পরে জানা গেছে */
    public function recordPast(string $key, string $type, string $message, CarbonInterface $from, bool $notified = false): void
    {
        Alert::create([
            'key' => $key, 'type' => $type, 'severity' => Alert::CRITICAL, 'message' => $message, 'status' => 'resolved',
            'opened_at' => $from, 'last_seen_at' => now(), 'resolved_at' => now(), 'notified_at' => $notified ? $from : null,
        ]);
    }

    /** @return list<string> বন্ধ রাখা ভাগ */
    public static function muted(): array
    {
        return array_values(array_intersect(array_keys(self::EVENTS), (array) Setting::get(Telegram::GROUP, self::MUTED)));
    }

    /** যেসব খবর এখনো যায়নি সেগুলো এক বার্তায় পাঠায় */
    public function flush(): void
    {
        if (! $this->telegram->configured() && ! $this->mail->configured()) {
            return;
        }
        Cache::lock('alerts.flush', 60)->get(function () {
            $muted = array_merge([], ...array_map(fn ($event) => self::EVENTS[$event], self::muted())); // Studio এর তালিকায় ঠিকই থাকে
            $pending = Alert::whereNotIn('type', $muted)->where(fn ($any) => $any
                ->where(fn ($q) => $q->active()->whereNull('notified_at'))
                ->orWhere(fn ($q) => $q->where('status', 'open')->where('severity', Alert::CRITICAL)->where('notified_at', '<', now()->subHours(self::REMIND_HOURS)))
                ->orWhere(fn ($q) => $q->where('status', 'resolved')->whereNull('resolve_notified_at')->where('resolved_at', '>', now()->subDay())))
                ->orderBy('opened_at')->limit(self::PER_MESSAGE)->get();

            if ($pending->isEmpty()) {
                return;
            }
            // যেকোনো একটায় গেলেই জানানো হয়েছে ধরা হয়
            $text = $pending->map(fn (Alert $alert) => $this->line($alert))->implode("\n\n");
            $sent = array_filter([$this->telegram->send($text), $this->mail->toOffice('সার্ভার ও সেবার অ্যালার্ট', $text)]);
            if (! $sent) {
                return;
            }
            foreach ($pending as $alert) {
                // পাঠানোর মাঝে অন্য প্রসেস অ্যালার্ট বদলাতে পারে, তাই শুধু এই দুই কলামই লেখা হয়
                Alert::whereKey($alert->id)->update($alert->status === 'resolved'
                    ? ['resolve_notified_at' => now(), 'notified_at' => $alert->notified_at ?? now()]
                    : ['notified_at' => now()]);
            }
        });
    }

    private function line(Alert $alert): string
    {
        $text = mb_substr($alert->message, 0, 220);
        if ($alert->status === 'resolved') {
            $for = $alert->opened_at->diffForHumans($alert->resolved_at, true);

            return $alert->notified_at
                ? "✅ ঠিক হয়েছে ({$for} পর): {$text}"
                : "✅ সমস্যা হয়েছিল, এখন ঠিক আছে: {$text}\n{$alert->opened_at->format('d-m-Y h:i A')} থেকে {$for}";
        }
        $icon = $alert->severity === Alert::CRITICAL ? '🔴' : '⚠️';

        return $alert->notified_at
            ? "{$icon} এখনো ঠিক হয়নি ({$alert->opened_at->diffForHumans(now(), true)}): {$text}"
            : "{$icon} {$text}";
    }
}
