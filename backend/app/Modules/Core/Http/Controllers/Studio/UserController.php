<?php

namespace App\Modules\Core\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Core\Http\Resources\ManagedUserResource;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\Trash;
use App\Modules\Core\Services\UserAccess;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Panel;
use App\Modules\Core\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/** Studio, স্টাফ ও রিসেলার প্যানেলের ইউজার ম্যানেজমেন্ট। কে কাকে বদলাতে পারবে: UserAccess। */
class UserController extends Controller
{
    use ApiResponse;

    private const RELATIONS = ['roles.permissions', 'branch', 'reseller', 'permissions', 'scopes'];

    public function __construct(private UserAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.search' => ['nullable', 'string', 'max:100'],
            'filter.panel' => ['nullable', Rule::in(Panel::USER_PANELS)],
            'filter.role' => ['nullable', Rule::in(array_keys(Panel::ROLES))],
            'filter.status' => ['nullable', 'in:active,inactive'],
            'filter.branch_id' => ['nullable', 'integer'],
        ])['filter'] ?? [];
        $own = $request->user()->branch_id;

        $users = User::with(self::RELATIONS)
            ->when($own, fn ($q) => $q->where('branch_id', $own))
            ->when($filter['search'] ?? null, function ($q, $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('mobile', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($filter['panel'] ?? null, fn ($q, $panel) => $q->whereHas('roles', fn ($r) => $r->where('panel', $panel)))
            ->when($filter['role'] ?? null, fn ($q, $role) => $q->whereHas('roles', fn ($r) => $r->where('name', $role)))
            ->when($filter['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filter['branch_id'] ?? null, fn ($q, $id) => $q->where('branch_id', $id))
            ->orderBy('name')->orderBy('id')
            ->paginate($this->perPage($request));

        return $this->paginated($users, ManagedUserResource::class);
    }

    /** ফর্মের ড্রপডাউন: যে রোল দেওয়া যাবে ও যে ব্রাঞ্চ বাছা যাবে */
    public function options(Request $request): JsonResponse
    {
        $actor = $request->user();

        return $this->ok([
            'roles' => Role::with('permissions')->orderBy('id')->get()->map(fn (Role $role) => [
                'name' => $role->name,
                'panel' => $role->panel,
                'assignable' => $actor->can('users.manage') && $this->access->canAssign($actor, $role),
                'permissions' => $role->permissions->pluck('name'),
            ]),
            'branches' => Branch::when($actor->branch_id, fn ($q, $id) => $q->whereKey($id))
                ->orderBy('name')->get(['id', 'code', 'name', 'status']),
            'all_branches' => $actor->branch_id === null,
            // বাড়তি অনুমতি: নিজের যা আছে শুধু তাই দেওয়া যায়
            'grantable' => $actor->isSuperAdmin() ? Permissions::all() : $actor->getAllPermissions()->pluck('name')->values(),
            // জোন/এলাকার সীমা বাছাইয়ের তালিকা (নিজে সীমিত হলে শুধু নিজের সীমার ভেতরের)
            ...$this->scopeOptions($actor),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $password = $request->validate($this->passwordRules())['password'];

        $user = DB::transaction(function () use ($data, $password) {
            $user = User::create(Arr::except($data, ['role', 'reseller', 'permissions', 'scopes']) + ['password' => $password]);
            $user->assignRole($data['role']);
            AuditLogger::log('role_changed', $user, [], ['role' => $data['role']]);
            $this->saveReseller($user, $data);
            $this->saveAccess($user, $data);

            return $user;
        });

        return $this->ok(new ManagedUserResource($user->load(self::RELATIONS)), 'ইউজার তৈরি হয়েছে', [], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->authorizeTarget($request, $user, allowSelf: true);
        $data = $this->validated($request, $user);

        DB::transaction(function () use ($user, $data) {
            $oldRole = $user->roles->first()?->name;
            $user->update(Arr::except($data, ['role', 'reseller', 'permissions', 'scopes']));
            if (isset($data['role']) && $data['role'] !== $oldRole) {
                $user->syncRoles($data['role']);
                AuditLogger::log('role_changed', $user, ['role' => $oldRole], ['role' => $data['role']]);
            }
            $this->saveReseller($user, $data);
            $this->saveAccess($user, $data);
        });

        return $this->ok(new ManagedUserResource($user->fresh(self::RELATIONS)), 'ইউজার আপডেট হয়েছে');
    }

    /** তালিকা থেকে সরাসরি চালু বা বন্ধ */
    public function status(Request $request, User $user): JsonResponse
    {
        $this->authorizeTarget($request, $user);
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];
        DB::transaction(function () use ($user, $active) {
            $user->update($status = ['status' => $active ? 'active' : 'inactive']);
            $user->reseller?->update($status); // রিসেলারের লগিনে দুটোই চালু লাগে
        });

        return $this->ok(['active' => $active], $active ? 'ইউজার চালু হয়েছে' : 'ইউজার বন্ধ করা হয়েছে, আর লগিন করতে পারবে না');
    }

    /** অন্য ইউজারের পাসওয়ার্ড রিসেট; তার চলমান সব সেশন শেষ হয়ে যায় (Sanctum AuthenticateSession পাসওয়ার্ড hash মেলায়) */
    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $this->authorizeTarget($request, $user);
        $data = $request->validate($this->passwordRules());

        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->saveQuietly();
        AuditLogger::log('password_reset', $user);

        return $this->ok(null, 'পাসওয়ার্ড রিসেট হয়েছে');
    }

    /** ফোন হারালে 2FA বন্ধ করে দেওয়া, যাতে ইউজার আবার চালু করতে পারে */
    public function resetTwoFactor(Request $request, User $user): JsonResponse
    {
        $this->authorizeTarget($request, $user);

        if ($user->two_factor_enabled) {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_enabled' => false])->saveQuietly();
            AuditLogger::log('two_factor_reset', $user);
        }

        return $this->ok(null, '2FA রিসেট হয়েছে');
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorizeTarget($request, $user);

        $reseller = $user->reseller;
        if ($reseller?->customers()->exists()) {
            return $this->fail('এই রিসেলারের কাস্টমার আছে, তাই মোছা যাবে না। দরকার হলে নিষ্ক্রিয় করুন।', 409);
        }
        if ($reseller && (float) $reseller->balance !== 0.0) {
            return $this->fail('এই রিসেলারের ব্যালেন্স শূন্য নয়, তাই মোছা যাবে না।', 409);
        }

        DB::transaction(function () use ($user, $reseller) {
            Trash::put($user, array_filter([$reseller]));
            $reseller?->delete();
            $user->delete();
            // মোবাইল ও ইমেইল unique — খালি করে দিলে একই নম্বরে আবার ইউজার বানানো যায় (আগের মান অডিট লগে থাকে)
            $user->forceFill(['mobile' => null, 'email' => null])->saveQuietly();
        });

        return $this->ok(null, 'ইউজার মুছে ফেলা হয়েছে');
    }

    // ── সহায়ক ─────────────────────────────────────────────

    private function authorizeTarget(Request $request, User $user, bool $allowSelf = false): void
    {
        $actor = $request->user();
        if ($user->is($actor)) {
            abort_unless($allowSelf, 409, 'নিজের অ্যাকাউন্টে এটি করা যাবে না। প্রোফাইল পেজ ব্যবহার করুন।');

            return;
        }
        abort_unless($this->access->canManage($actor, $user), 403);
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $actor = $request->user();
        $self = $user?->is($actor) ?? false;

        if (is_string($request->input('mobile'))) {
            // +88 / 88, ফাঁকা ও ড্যাশ বাদ → 01XXXXXXXXX
            $mobile = preg_replace('/[\s-]+/', '', $request->input('mobile'));
            $request->merge(['mobile' => preg_replace('/^\+?88(?=01)/', '', $mobile) ?: null]);
        }

        // নিজের রোল, স্ট্যাটাস বা ব্রাঞ্চ নিজে বদলানো যায় না
        $roleName = $self ? $user->roles->first()?->name
            : $request->validate(['role' => ['required', Rule::in(array_keys(Panel::ROLES))]])['role'];
        $panel = Panel::ROLES[$roleName] ?? null;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            // স্টাফ ও রিসেলার মোবাইল দিয়ে লগিন করে; Studio তে মোবাইল বা ইমেইল যেকোনো একটা
            'mobile' => [$panel === Panel::STUDIO ? 'required_without:email' : 'required', 'nullable', 'regex:/^01[3-9]\d{8}$/',
                Rule::unique('users')->ignore($user)],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('users')->ignore($user)],
        ], [
            'mobile.regex' => 'সঠিক মোবাইল নম্বর দিন (01XXXXXXXXX)',
            'mobile.required_without' => 'মোবাইল নম্বর বা ইমেইল দিন',
        ]);
        if ($self) {
            return $data;
        }

        $data += $request->validate([
            'status' => ['required', 'in:active,inactive'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);
        // ব্রাঞ্চ-নির্দিষ্ট এডমিন শুধু নিজের ব্রাঞ্চে ইউজার বানাতে পারে
        $data['branch_id'] = $actor->branch_id ?? $data['branch_id'] ?? null;

        $role = Role::with('permissions')->where('name', $roleName)->firstOrFail();
        if (! $this->access->canAssign($actor, $role)) {
            throw ValidationException::withMessages(['role' => 'এই রোল দেওয়ার অনুমতি আপনার নেই']);
        }
        $data['role'] = $roleName;

        // রিসেলারের সাথে ব্যালেন্স ও কাস্টমার জড়িত, তাই রিসেলার ↔ অন্য রোল বদলানো যায় না
        if ($user && ($user->panel() === Panel::RESELLER) !== ($panel === Panel::RESELLER)) {
            throw ValidationException::withMessages(['role' => 'রিসেলার ও অন্য রোলের মধ্যে বদলানো যায় না। নতুন ইউজার তৈরি করুন।']);
        }

        $data += $this->accessData($request, $actor, $user, $panel, $data['branch_id'], $role->permissions->pluck('name')->all());

        if ($panel === Panel::RESELLER) {
            $max = $request->input('reseller.commission_type') === 'percent' ? 'max:100' : 'max:9999999999';
            $data['reseller'] = $request->validate([
                'reseller.name' => ['required', 'string', 'max:150'],
                'reseller.commission_type' => ['required', 'in:percent,fixed'],
                'reseller.commission_value' => ['required', 'numeric', 'min:0', $max],
                'reseller.credit_limit' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            ])['reseller'];
        }

        return $data;
    }

    private function saveReseller(User $user, array $data): void
    {
        if (! isset($data['reseller'])) {
            return;
        }
        // রিসেলার প্যানেলে লগিন করতে users ও resellers দুটোই active হতে হয় (EnsurePanel)
        $user->reseller()->updateOrCreate([], $data['reseller'] + [
            'branch_id' => $data['branch_id'],
            'mobile' => $data['mobile'],
            'status' => $data['status'],
        ]);
    }

    /**
     * ইউজারভিত্তিক বাড়তি অনুমতি (শুধু Studio রোলে) ও জোন/এলাকার সীমা (Studio ও স্টাফ)।
     * রিকোয়েস্টে না থাকলে (এডিটে) আগের মতো থাকে।
     *
     * @return array{permissions?: list<string>, scopes?: array{zones: list<int>, areas: list<int>}}
     */
    private function accessData(Request $request, User $actor, ?User $user, ?string $panel, ?int $branchId, array $rolePermissions): array
    {
        $input = $request->validate([
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::in(Permissions::all())],
            'scope_zone_ids' => ['sometimes', 'array'],
            'scope_zone_ids.*' => ['integer', 'distinct'],
            'scope_area_ids' => ['sometimes', 'array'],
            'scope_area_ids.*' => ['integer', 'distinct'],
        ]);
        $out = [];

        if (array_key_exists('permissions', $input) || ! $user || $panel !== Panel::STUDIO) {
            // রোলে যা আছে তা বাদ, শুধু বাড়তিগুলো থাকে
            $permissions = $panel === Panel::STUDIO
                ? array_values(array_diff(Permissions::normalize(array_values($input['permissions'] ?? [])), $rolePermissions)) : [];
            if (! $this->access->canGrant($actor, $permissions)) {
                throw ValidationException::withMessages(['permissions' => 'নিজের নেই এমন অনুমতি দেওয়া যায় না']);
            }
            $out['permissions'] = $permissions;
        }

        $touched = array_key_exists('scope_zone_ids', $input) || array_key_exists('scope_area_ids', $input);
        if ($touched || ! $user || $panel === Panel::RESELLER) {
            $zones = $panel === Panel::RESELLER ? [] : array_map('intval', $input['scope_zone_ids'] ?? []);
            $areas = $panel === Panel::RESELLER ? [] : array_map('intval', $input['scope_area_ids'] ?? []);
            $zoneOk = count($zones) === Zone::whereIn('id', $zones)->when($branchId, fn ($q, $b) => $q->where('branch_id', $b))->count();
            $areaOk = count($areas) === Area::whereIn('id', $areas)->when($branchId, fn ($q, $b) => $q->whereHas('zone', fn ($z) => $z->where('branch_id', $b)))->count();
            if (! $zoneOk || ! $areaOk) {
                throw ValidationException::withMessages(['scope_zone_ids' => 'জোন/এলাকা ইউজারের ব্রাঞ্চের ভেতরে হতে হবে']);
            }
            if (! $this->access->withinScope($actor, $zones, $areas)) {
                throw ValidationException::withMessages(['scope_zone_ids' => 'আপনার নিজের জোন/এলাকার বাইরে দেওয়া যায় না']);
            }
            $out['scopes'] = ['zones' => $zones, 'areas' => $areas];
        }

        return $out;
    }

    private function saveAccess(User $user, array $data): void
    {
        if (array_key_exists('permissions', $data)) {
            $old = $user->getDirectPermissions()->pluck('name')->sort()->values()->all();
            $new = collect($data['permissions'])->sort()->values()->all();
            if ($old !== $new) {
                $user->syncPermissions($new);
                AuditLogger::log('permissions_changed', $user, ['permissions' => $old], ['permissions' => $new]);
            }
        }
        if (array_key_exists('scopes', $data)) {
            $current = $user->scopes()->get(['scope_type', 'scope_id']);
            $old = ['zones' => $current->where('scope_type', 'zone')->pluck('scope_id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
                'areas' => $current->where('scope_type', 'area')->pluck('scope_id')->map(fn ($id) => (int) $id)->sort()->values()->all()];
            $new = ['zones' => collect($data['scopes']['zones'])->sort()->values()->all(), 'areas' => collect($data['scopes']['areas'])->sort()->values()->all()];
            if ($old !== $new) {
                $user->scopes()->delete();
                $user->scopes()->createMany([
                    ...array_map(fn ($id) => ['scope_type' => 'zone', 'scope_id' => $id], $new['zones']),
                    ...array_map(fn ($id) => ['scope_type' => 'area', 'scope_id' => $id], $new['areas']),
                ]);
                $user->forgetLocationScope();
                AuditLogger::log('scopes_changed', $user, $old, $new);
            }
        }
    }

    /** @return array{zones: mixed, areas: mixed, my_scope: array{zones: list<int>, areas: list<int>}|null} */
    private function scopeOptions(User $actor): array
    {
        $scope = $actor->isSuperAdmin() ? null : $actor->locationScope();
        $own = $actor->branch_id;

        return [
            'my_scope' => $scope,
            'zones' => Zone::when($own, fn ($q) => $q->where('branch_id', $own))
                ->when($scope, fn ($q) => $q->where(fn ($w) => $w->whereIn('id', $scope['zones'] ?: [0])
                    ->orWhereIn('id', Area::whereIn('id', $scope['areas'] ?: [0])->select('zone_id'))))
                ->orderBy('name')->get(['id', 'branch_id', 'name']),
            'areas' => Area::when($own, fn ($q) => $q->whereHas('zone', fn ($z) => $z->where('branch_id', $own)))
                ->when($scope, fn ($q) => $q->where(fn ($w) => $w->whereIn('zone_id', $scope['zones'] ?: [0])->orWhereIn('id', $scope['areas'] ?: [0])))
                ->orderBy('name')->get(['id', 'zone_id', 'parent_id', 'name']),
        ];
    }

    private function passwordRules(): array
    {
        return ['password' => ['required', 'string', 'max:255', Password::min(8)->letters()->numbers()]];
    }
}
