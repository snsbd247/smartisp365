<?php

namespace App\Modules\Notification\Services;

use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Services\Sms\DeliveryReport;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * প্রোভাইডারের ডেলিভারি রিপোর্ট: SMS সত্যিই ফোনে পৌঁছেছে কি না।
 * দুই পথে আসে — প্রোভাইডার নিজে জানায় (webhook) অথবা আমরা জিজ্ঞেস করি (`sms:delivery`)।
 */
final class SmsDelivery
{
    /** কত দিন আগের পাঠানো SMS এর খোঁজ নেওয়া হবে */
    public const WINDOW_DAYS = 3;

    /** এক দফায় সর্বোচ্চ কয়টা message id প্রোভাইডারকে জিজ্ঞেস করা হবে */
    public const BATCH = 100;

    /** প্রোভাইডারের লেখা অবস্থা → delivered / failed / pending */
    public static function map(?string $text): string
    {
        $value = strtolower(trim((string) $text));
        if ($value === '') {
            return 'pending';
        }
        foreach (['fail', 'reject', 'expire', 'undeliv', 'not deliver', 'blocked', 'invalid', 'error', 'cancel', 'unknown'] as $word) {
            if (str_contains($value, $word)) {
                return 'failed';
            }
        }
        foreach (['deliver', 'dlvrd', 'success', 'handset'] as $word) {
            if (str_contains($value, $word)) {
                return 'delivered';
            }
        }

        return 'pending';
    }

    /** লগে অবস্থা বসানো (শুধু পাঠানো SMS এ); বদলালে true */
    public function apply(NotificationLog $log, string $status, ?string $note = null): bool
    {
        if ($log->status !== 'sent' || ! in_array($status, ['delivered', 'failed'], true)) {
            return false;
        }
        $log->update($status === 'delivered'
            ? ['status' => 'delivered', 'delivered_at' => now(), 'error' => null]
            : ['status' => 'failed', 'error' => mb_substr('ফোনে পৌঁছায়নি'.($note ? ': '.$note : ''), 0, 480)]);

        return true;
    }

    /** প্রোভাইডারের message id দিয়ে খুঁজে অবস্থা বসানো (webhook) */
    public function byMessageId(string $messageId, string $status, ?string $note = null): ?NotificationLog
    {
        $log = NotificationLog::where('provider_message_id', $messageId)
            ->where('created_at', '>=', now()->subDays(self::WINDOW_DAYS + 4))->latest('id')->first();

        return $log && $this->apply($log, $status, $note) ? $log : null;
    }

    /** প্রোভাইডারকে জিজ্ঞেস করে বাকিগুলোর অবস্থা নেওয়া; কয়টা জানা গেল */
    public function poll(): int
    {
        $gateway = SmsSettings::gateway();
        if (! $gateway instanceof DeliveryReport) {
            return 0;
        }
        $logs = NotificationLog::where('status', 'sent')->where('provider', $gateway->name())
            ->whereNotNull('provider_message_id')->where('sent_at', '>=', now()->subDays(self::WINDOW_DAYS))
            ->latest('id')->limit(self::BATCH)->get();
        if ($logs->isEmpty()) {
            return 0;
        }
        try {
            $statuses = $gateway->delivery($logs->pluck('provider_message_id')->all());
        } catch (Throwable $e) {
            Log::warning('ডেলিভারি রিপোর্ট আনতে সমস্যা: '.$e::class);

            return 0;
        }
        $done = 0;
        foreach ($logs as $log) {
            $status = $statuses[(string) $log->provider_message_id] ?? 'pending';
            $done += $this->apply($log, $status) ? 1 : 0;
        }

        return $done;
    }
}
