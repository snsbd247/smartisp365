<?php

namespace App\Modules\Notification\Services;

use App\Modules\Core\Models\User;
use App\Modules\Notification\Notifications\PanelNotice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ইউজারকে নোটিফিকেশন (বেল)। নিজের কাজের খবর নিজেকে দেওয়া হয় না।
 * নোটিফিকেশন না গেলে মূল কাজ থামে না।
 */
final class Notify
{
    public static function user(?User $user, string $kind, string $title, ?string $body = null, ?string $link = null): void
    {
        if (! $user || $user->id === Auth::guard('web')->id() || ! $user->isActive()) {
            return;
        }
        try {
            $user->notify(new PanelNotice($kind, mb_substr($title, 0, 150), $body ? mb_substr($body, 0, 500) : null, $link));
        } catch (Throwable $e) {
            Log::warning('নোটিফিকেশন যায়নি: '.$e->getMessage());
        }
    }

    /** @param iterable<User> $users */
    public static function users(iterable $users, string $kind, string $title, ?string $body = null, ?string $link = null): void
    {
        foreach ($users as $user) {
            self::user($user, $kind, $title, $body, $link);
        }
    }
}
