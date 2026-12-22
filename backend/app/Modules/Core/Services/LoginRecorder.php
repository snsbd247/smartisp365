<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\LoginActivity;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/** লগিন ইতিহাস (`login_activities`) লেখা। লেখা না গেলেও লগিন আটকায় না। */
class LoginRecorder
{
    public static function record(Request $request, string $panel, string $status, ?User $user = null, ?Customer $customer = null): void
    {
        try {
            LoginActivity::create([
                'panel' => $panel,
                'user_id' => $user?->id,
                'customer_id' => $customer?->id,
                'login' => Str::limit(trim((string) $request->input('login')), 150, '') ?: null,
                'ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 255, '') ?: null,
                'status' => $status,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
