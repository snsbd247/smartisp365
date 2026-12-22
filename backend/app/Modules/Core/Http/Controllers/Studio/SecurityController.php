<?php

namespace App\Modules\Core\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\LoginActivity;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\UserAccess;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Panel;
use App\Modules\Core\Support\UserAgent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * লগিন ইতিহাস, এখন অনলাইন ইউজার ও জোর করে লগআউট।
 * অনলাইন = Laravel এর `sessions` টেবিলে (SESSION_DRIVER=database) সেশনের মেয়াদের ভেতরে কাজ করেছে এমন ইউজার।
 */
class SecurityController extends Controller
{
    use ApiResponse;

    public function __construct(private UserAccess $access) {}

    public function logins(Request $request): JsonResponse
    {
        $filter = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.status' => ['nullable', Rule::in(LoginActivity::STATUSES)],
            'filter.panel' => ['nullable', Rule::in([...Panel::USER_PANELS, 'portal'])],
            'filter.user_id' => ['nullable', 'integer'],
            'filter.search' => ['nullable', 'string', 'max:100'],
            'filter.from' => ['nullable', 'date'],
            'filter.to' => ['nullable', 'date'],
        ])['filter'] ?? [];
        $own = $request->user()->branch_id;

        $page = LoginActivity::with(['user.roles', 'customer'])
            // ব্রাঞ্চ-নির্দিষ্ট ইউজার নিজের ব্রাঞ্চের ইউজার/কাস্টমারের লগিন দেখে
            ->when($own, fn ($q) => $q->where(fn ($w) => $w->whereHas('user', fn ($u) => $u->where('branch_id', $own))
                ->orWhereHas('customer', fn ($c) => $c->withoutGlobalScopes()->where('branch_id', $own))))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['panel'] ?? null, fn ($q, $v) => $q->where('panel', $v))
            ->when($filter['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filter['search'] ?? null, function ($q, $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('login', 'like', $like)->orWhere('ip', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)));
            })
            ->when($filter['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($filter['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', now()->parse($v)->addDay()->startOfDay()))
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->ok(collect($page->items())->map(fn (LoginActivity $a) => $this->loginRow($a)), '', [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ]);
    }

    /** নিজের সাম্প্রতিক লগিন (প্রোফাইল পেজ) */
    public function mine(Request $request): JsonResponse
    {
        return $this->ok(LoginActivity::where('user_id', $request->user()->id)->latest('id')->limit(10)->get()
            ->map(fn (LoginActivity $a) => $this->loginRow($a, false)));
    }

    public function sessions(Request $request): JsonResponse
    {
        $actor = $request->user();
        $since = now()->subMinutes((int) config('session.lifetime'))->getTimestamp();
        $rows = DB::table(config('session.table', 'sessions'))
            ->whereNotNull('user_id')->where('last_activity', '>=', $since)
            ->orderByDesc('last_activity')->limit(500)
            ->get(['id', 'user_id', 'ip_address', 'user_agent', 'last_activity']);
        $users = User::with(['roles.permissions', 'branch', 'permissions', 'scopes'])->whereIn('id', $rows->pluck('user_id')->unique())->get()->keyBy('id');
        $current = $request->hasSession() ? $request->session()->getId() : null;

        return $this->ok($rows
            ->filter(fn ($s) => isset($users[$s->user_id]) && $actor->seesBranch($users[$s->user_id]->branch_id))
            ->map(function ($s) use ($users, $actor, $current) {
                $user = $users[$s->user_id];

                return [
                    'key' => sha1($s->id), // আসল সেশন আইডি কখনো বাইরে যায় না
                    'user' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->roles->first()?->name, 'panel' => $user->panel(),
                        'branch' => $user->branch?->name],
                    'ip' => $s->ip_address,
                    'device' => UserAgent::summary($s->user_agent),
                    'last_activity' => now()->setTimestamp($s->last_activity)->toIso8601String(),
                    'current' => $s->id === $current,
                    'can_logout' => $user->id !== $actor->id && $this->access->canManage($actor, $user),
                ];
            })->values(), '', ['minutes' => (int) config('session.lifetime')]);
    }

    /** ইউজারের সব সেশন শেষ, "মনে রাখুন" কুকি ও API টোকেনও বাতিল */
    public function forceLogout(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();
        abort_if($user->is($actor), 409, 'নিজেকে এভাবে লগআউট করা যায় না');
        abort_unless($this->access->canManage($actor, $user), 403);

        $count = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        $user->tokens()->delete();
        AuditLogger::log('force_logout', $user, [], ['sessions' => $count]);

        return $this->ok(['sessions' => $count], "{$user->name} কে লগআউট করা হয়েছে");
    }

    private function loginRow(LoginActivity $a, bool $who = true): array
    {
        return [
            'id' => $a->id,
            'panel' => $a->panel,
            'status' => $a->status,
            'login' => $a->login,
            'ip' => $a->ip,
            'device' => UserAgent::summary($a->user_agent),
            'created_at' => $a->created_at?->toIso8601String(),
        ] + ($who ? [
            'user' => $a->user ? ['id' => $a->user->id, 'name' => $a->user->name, 'role' => $a->user->roles->first()?->name] : null,
            'customer' => $a->customer?->only(['id', 'code', 'name']),
        ] : []);
    }
}
