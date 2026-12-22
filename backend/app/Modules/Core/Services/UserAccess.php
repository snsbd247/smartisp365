<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Area;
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

        return $target->roles->every(fn (Role $role) => $this->canAssign($actor, $role))
            && $this->canGrant($actor, $target->getDirectPermissions()->pluck('name')->all())
            && $this->withinScope($actor,
                $target->scopes->where('scope_type', 'zone')->pluck('scope_id')->all(),
                $target->scopes->where('scope_type', 'area')->pluck('scope_id')->all());
    }

    /** ইউজারভিত্তিক বাড়তি অনুমতি: নিজের যা আছে শুধু তাই দেওয়া যায় */
    public function canGrant(User $actor, array $permissions): bool
    {
        return $actor->isSuperAdmin() || collect($permissions)->diff($actor->getAllPermissions()->pluck('name'))->isEmpty();
    }

    /**
     * জোন/এলাকায় সীমিত ইউজার শুধু নিজের সীমার ভেতরের ইউজার বানাতে বা বদলাতে পারে,
     * সীমাহীন (পুরো ব্রাঞ্চ দেখে এমন) ইউজার নয়।
     *
     * @param  int[]  $zones
     * @param  int[]  $areas
     */
    public function withinScope(User $actor, array $zones, array $areas): bool
    {
        $scope = $actor->isSuperAdmin() ? null : $actor->locationScope();
        if (! $scope) {
            return true;
        }
        if (! $zones && ! $areas) {
            return false;
        }
        $zoneOf = Area::whereIn('id', $areas)->pluck('zone_id', 'id');
        foreach ($zones as $zone) {
            if (! in_array((int) $zone, $scope['zones'], true)) {
                return false;
            }
        }
        foreach ($areas as $area) {
            if (! in_array((int) $area, $scope['areas'], true) && ! in_array((int) ($zoneOf[$area] ?? 0), $scope['zones'], true)) {
                return false;
            }
        }

        return true;
    }
}
