<?php

namespace Database\Seeders;

use App\Modules\Core\Support\Panel;
use App\Modules\Core\Support\Permissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** সব রোল, তাদের প্যানেল ও অনুমতি (database_schema.md §১); বারবার চালালেও সমস্যা নেই */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Panel::ROLES as $name => $panel) {
            Role::updateOrCreate(['name' => $name, 'guard_name' => 'web'], ['panel' => $panel]);
        }

        $new = [];
        foreach (Permissions::all() as $name) {
            if (Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'])->wasRecentlyCreated) {
                $new[] = $name;
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // শুধু নতুন অনুমতির ডিফল্ট দেওয়া হয় — মালিকের বদলানো অনুমতি অক্ষত থাকে
        foreach (Permissions::DEFAULTS as $role => $defaults) {
            $grant = $defaults === ['*'] ? $new : array_values(array_intersect($new, $defaults));
            if ($grant) {
                Role::findByName($role, 'web')->givePermissionTo($grant);
            }
        }
    }
}
