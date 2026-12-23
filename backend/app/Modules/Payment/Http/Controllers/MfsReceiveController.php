<?php

namespace App\Modules\Payment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Payment\Models\MfsDevice;
use App\Modules\Payment\Services\MfsInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Android ফোনের SMS forwarder অ্যাপ এখানে SMS পাঠায় (POST /api/v1/mfs/inbox)।
 * টোকেন: হেডার `X-Device-Token` বা `Authorization: Bearer ...`, না পারলে `?token=`।
 * লেখা: text / message / body / msg / content; প্রেরক: from / sender / address / phone; সময়: receivedStamp / sentStamp / received_at / timestamp
 */
class MfsReceiveController extends Controller
{
    use ApiResponse;

    public function store(Request $request, MfsInbox $inbox): JsonResponse
    {
        $device = MfsDevice::findByToken($request->header('X-Device-Token') ?: $request->bearerToken() ?: (string) $request->input('token'));
        if (! $device) {
            return $this->fail('টোকেন সঠিক নয়', 401);
        }
        $text = self::first($request, ['text', 'message', 'body', 'msg', 'content', 'sms']);
        if ($text === null || trim($text) === '') {
            return $this->fail('SMS এর লেখা পাওয়া যায়নি', 422, ['text' => ['SMS এর লেখা দিন']]);
        }
        $message = $inbox->receive($device, self::first($request, ['from', 'sender', 'address', 'phone', 'number']), mb_substr($text, 0, 2000),
            self::time(self::first($request, ['receivedStamp', 'received_at', 'sentStamp', 'timestamp', 'time', 'date'])));

        return $this->ok(['id' => $message->id, 'status' => $message->status]);
    }

    private static function first(Request $request, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $request->input($key);
            if (is_scalar($value) && (string) $value !== '') {
                return (string) $value;
            }
        }

        return null;
    }

    /** মিলিসেকেন্ড/সেকেন্ডের timestamp বা লেখা তারিখ */
    private static function time(?string $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }
        try {
            if (ctype_digit($value)) {
                return Carbon::createFromTimestamp(strlen($value) > 11 ? intdiv((int) $value, 1000) : (int) $value, config('app.timezone'));
            }

            return Carbon::parse($value, config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
