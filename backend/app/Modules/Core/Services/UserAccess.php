<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\User;
use Spatie\Permission\Models\Role;

/**
 * কে কোন ইউজারকে ম্যানেজ করতে ও কোন রোল দিতে পারবে।
 * মূল নিয়ম: নিজের চেয়ে বেশি অনুমতির কাউকে বানানো বা বদলানো যাবে না (privilege escalation আটকাতে)।
 */
class UserAccess
{
    public function canAssign(User $actor, Role $role): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }
        if ($role->name === 'super_admin') {
            return false;
        }

        return $role->permissions->pluck('name')
            ->diff($actor->getAllPermissions()->pluck('name'))
            ->isEmpty();
    }

    public function canManage(User $actor, User $target): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }
        if (! $actor->can('users.manage') || ! $actor->seesBranch($target->branch_id)) {
            return false;
        }

        return $target->roles->every(fn (Role $role) => $this->canAssign($actor, $role));
    }
}
