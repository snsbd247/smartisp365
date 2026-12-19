<?php

namespace App\Modules\Core\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Panel;
use App\Modules\Core\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/** রোল ও অনুমতি। রোলের তালিকা স্থির (Panel::ROLES); Studio রোলের অনুমতি শুধু সুপার এডমিন বদলাতে পারে। */
class RoleController extends Controller
{
    use ApiResponse;

    public function index(): JsonResponse
    {
        $counts = User::query()
            ->join('model_has_roles', fn ($j) => $j->on('model_has_roles.model_id', '=', 'users.id')
                ->where('model_has_roles.model_type', (new User)->getMorphClass()))
            ->groupBy('model_has_roles.role_id')
            ->selectRaw('model_has_roles.role_id, count(*) as total')
            ->pluck('total', 'role_id');

        $roles = Role::with('permissions')->orderBy('id')->get()->map(fn (Role $role) => [
            'id' => $role->id,
            'name' => $role->name,
            'panel' => $role->panel,
            'users_count' => (int) ($counts[$role->id] ?? 0),
            'permissions' => $role->name === 'super_admin' ? Permissions::all() : $role->permissions->pluck('name'),
            'editable' => $this->editable($role),
        ]);

        return $this->ok(['roles' => $roles, 'permission_groups' => Permissions::GROUPS]);
    }

    public function updatePermissions(Request $request, Role $role): JsonResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        if (! $this->editable($role)) {
            return $this->fail('এই রোলের অনুমতি বদলানো যায় না', 409);
        }

        $data = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(Permissions::all())],
        ]);

        $old = $role->permissions->pluck('name')->sort()->values()->all();
        $new = collect(Permissions::normalize($data['permissions']))->sort()->values()->all();
        if ($old !== $new) {
            $role->syncPermissions($new);
            AuditLogger::log('role_permissions_updated', $role, ['permissions' => $old], ['permissions' => $new]);
        }

        return $this->ok(['id' => $role->id, 'permissions' => $new], 'অনুমতি সংরক্ষণ হয়েছে');
    }

    private function editable(Role $role): bool
    {
        return $role->panel === Panel::STUDIO && $role->name !== 'super_admin';
    }
}
