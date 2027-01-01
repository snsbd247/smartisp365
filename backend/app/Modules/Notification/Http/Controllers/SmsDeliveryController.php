<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Notification\Services\SmsDelivery;
use App\Modules\Notification\Services\SmsSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * প্রোভাইডার এখানে ডেলিভারি রিপোর্ট পাঠায় (POST /api/v1/sms/dlr/{token})।
 * টোকেন: সেটিংস → SMS এ দেখানো URL এর শেষ অংশ।
 * message id: message_id / messageid / msgid / request_id / id; অবস্থা: status / msgstatus / dlr / state
 * একসাথে অনেকগুলোও পাঠানো যায়: {"reports": [{...}, {...}]}
 */
class SmsDeliveryController extends Controller
{
    use ApiResponse;

    private const MAX = 200;

    public function store(Request $request, string $token, SmsDelivery $delivery): JsonResponse
    {
        if (! hash_equals(SmsSettings::dlrToken(), $token)) {
            return $this->fail('টোকেন সঠিক নয়', 401);
        }
        $reports = $request->input('reports');
        $reports = is_array($reports) && $reports !== [] ? $reports : [$request->all()];
        $done = 0;
        foreach (array_slice($reports, 0, self::MAX) as $report) {
            if (! is_array($report)) {
                continue;
            }
            $id = self::first($report, ['message_id', 'messageid', 'msgid', 'request_id', 'requestid', 'id']);
            $status = SmsDelivery::map(self::first($report, ['status', 'msgstatus', 'dlr', 'dlr_status', 'state', 'delivery_status']));
            if ($id !== null && $status !== 'pending' && $delivery->byMessageId($id, $status, self::first($report, ['error', 'reason', 'description']))) {
                $done++;
            }
        }

        return $this->ok(['updated' => $done]);
    }

    private static function first(array $report, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $report[$key] ?? null;
            if (is_scalar($value) && (string) $value !== '') {
                return mb_substr((string) $value, 0, 100);
            }
        }

        return null;
    }
}
