<?php

namespace App\Modules\Notification\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Notification\Models\Alert;

/**
 * গুরুতর অ্যালার্ট নির্ধারিত সময়ের বেশি খোলা থাকলে দায়িত্বশীলদের SMS।
 * Telegram বা ইমেইল চোখে না পড়লেও যেন খবর পৌঁছায়। একই অ্যালার্টে একবারই যায়।
 */
final class AlertEscalation
{
    public const GROUP = Telegram::GROUP;

    public const DEFAULTS = [
        'escalate_minutes' => 15,  // কত মিনিট খোলা থাকলে SMS; 0 = বন্ধ
        'escalate_mobiles' => '',  // কমা দিয়ে নম্বর
    ];

    public function __construct(private SmsService $sms) {}

    public static function settings(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(Setting::group(self::GROUP), self::DEFAULTS));
    }

    /** @return string[] */
    public static function mobiles(): array
    {
        $out = [];
        foreach (explode(',', (string) self::settings()['escalate_mobiles']) as $raw) {
            if ($number = SmsService::normalize($raw)) {
                $out[$number] = $number;
            }
        }

        return array_values($out);
    }

    /** @return int কয়টা অ্যালার্টের খবর গেল */
    public function run(): int
    {
        $minutes = (int) self::settings()['escalate_minutes'];
        $mobiles = self::mobiles();
        if ($minutes <= 0 || ! $mobiles) {
            return 0;
        }
        $alerts = Alert::active()->whereNull('escalated_at')->where('severity', Alert::CRITICAL)
            ->where('opened_at', '<=', now()->subMinutes($minutes))->orderBy('id')->limit(20)->get();
        foreach ($alerts as $alert) {
            $body = 'জরুরি: '.mb_substr((string) $alert->message, 0, 110)
                .' ('.$alert->opened_at->diffForHumans(['short' => true, 'parts' => 1]).' ধরে)';
            foreach ($mobiles as $to) {
                $this->sms->send($to, $body, ['kind' => 'alert_escalation', 'alert_id' => $alert->id]);
            }
            $alert->update(['escalated_at' => now()]);
        }

        return $alerts->count();
    }
}
