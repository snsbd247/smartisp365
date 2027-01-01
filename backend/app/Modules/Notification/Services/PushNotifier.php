<?php

namespace App\Modules\Notification\Services;

use App\Modules\Notification\Models\CustomerAppDevice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** কাস্টমার অ্যাপে push notification (Expo push API) */
class PushNotifier
{
    private const URL = 'https://exp.host/--/api/v2/push/send';

    private const BATCH = 100;

    /** কয়টা ডিভাইসে গেল; কোনো সমস্যায় ব্যতিক্রম ছোঁড়ে না */
    public function toCustomer(int $customerId, string $title, string $body, array $data = []): int
    {
        try {
            $tokens = CustomerAppDevice::where('customer_id', $customerId)->pluck('token');
        } catch (Throwable $e) {
            Log::warning('Push যায়নি: '.$e::class);

            return 0;
        }

        return (int) $tokens->chunk(self::BATCH)
            ->sum(fn ($batch) => $this->sendBatch($batch->values()->all(), $title, $body, $data));
    }

    private function sendBatch(array $tokens, string $title, string $body, array $data): int
    {
        try {
            $message = ['title' => $title, 'body' => $body, 'sound' => 'default', 'channelId' => 'default']
                + ($data ? ['data' => $data] : []);
            $response = Http::timeout(10)->acceptJson()->post(self::URL, array_map(fn ($token) => ['to' => $token] + $message, $tokens));
            if (! $response->successful()) {
                Log::warning('Push যায়নি', ['status' => $response->status(), 'reason' => $response->json('errors.0.code')]);

                return 0;
            }
            $sent = 0;
            $gone = [];
            // উত্তরের টিকেটগুলো টোকেনের একই ক্রমে আসে
            foreach ((array) $response->json('data') as $i => $ticket) {
                if (($ticket['status'] ?? null) === 'ok') {
                    $sent++;

                    continue;
                }
                $reason = $ticket['details']['error'] ?? null;
                if ($reason === 'DeviceNotRegistered' && isset($tokens[$i])) {
                    $gone[] = $tokens[$i];
                } else {
                    Log::warning('Push যায়নি', ['status' => $response->status(), 'reason' => $reason]); // বার্তায় token থাকে, তাই লেখা হয় না
                }
            }
            if ($gone) {
                CustomerAppDevice::whereIn('token', $gone)->delete(); // অ্যাপ মুছে ফেলা ফোন
            }

            return $sent;
        } catch (Throwable $e) {
            Log::warning('Push যায়নি: '.$e::class);

            return 0;
        }
    }
}
