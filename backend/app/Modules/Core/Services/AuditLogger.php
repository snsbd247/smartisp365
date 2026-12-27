<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** সব write অপারেশন, লগিন/লগআউট, লগ সার্চ, রিস্টোর — audit_logs এ (architecture.md §১১) */
class AuditLogger
{
    /** এই ফিল্ডগুলোর মান কখনো লগে যাবে না */
    public const MASKED = ['password', 'portal_password', 'two_factor_secret', 'remember_token', 'nid_number', 'nid_hash', 'bank_account', 'path', 'token_hash', 'community', 'write_community', 'snmp_v3', 'radius_secret', 'pull_key', 'pull_hash'];

    public static function log(string $action, ?Model $model = null, array $old = [], array $new = [], ?int $userId = null): void
    {
        $request = request();

        AuditLog::create([
            'user_id' => $userId ?? Auth::guard('web')->id(),
            'action' => $action,
            'auditable_type' => $model?->getMorphClass(),
            'auditable_id' => $model?->getKey(),
            'old_values' => self::mask($old) ?: null,
            'new_values' => self::mask($new) ?: null,
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 500) : null,
        ]);
    }

    public static function mask(array $values): array
    {
        foreach (self::MASKED as $field) {
            if (array_key_exists($field, $values)) {
                $values[$field] = '***';
            }
        }

        return $values;
    }
}
