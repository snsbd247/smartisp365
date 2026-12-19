<?php

namespace Database\Seeders;

use App\Modules\Core\Support\Panel;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** সব রোল ও তাদের প্যানেল (database_schema.md §১); বারবার চালালেও সমস্যা নেই */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Panel::ROLES as $name => $panel) {
            Role::updateOrCreate(['name' => $name, 'guard_name' => 'web'], ['panel' => $panel]);
        }
    }
}
