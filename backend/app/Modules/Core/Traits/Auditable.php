<?php

namespace App\Modules\Core\Traits;

use App\Modules\Core\Services\AuditLogger;

/** Model এর created/updated/deleted অটো audit_logs এ যাবে */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function ($model) {
            AuditLogger::log('created', $model, [], $model->getAttributes());
        });

        static::updated(function ($model) {
            $changes = $model->getChanges();
            unset($changes['updated_at'], $changes['last_login_at'], $changes['last_login_ip'],
                $changes['portal_last_login_at'], $changes['remember_token'], $changes['sync_status'], $changes['sync_error']);
            if (! $changes) {
                return;
            }
            $old = array_intersect_key($model->getOriginal(), $changes);
            AuditLogger::log('updated', $model, $old, $changes);
        });

        static::deleted(function ($model) {
            AuditLogger::log('deleted', $model, $model->getAttributes());
        });
    }
}
