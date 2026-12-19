<?php

namespace Database\Seeders;

use App\Modules\Core\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * প্রথম সুপার এডমিন। .env থেকে SUPERADMIN_NAME / SUPERADMIN_EMAIL / SUPERADMIN_MOBILE / SUPERADMIN_PASSWORD;
 * পাসওয়ার্ড না দিলে র‍্যান্ডম পাসওয়ার্ড তৈরি হয়ে কনসোলে একবার দেখাবে। আগে থেকে সুপার এডমিন থাকলে কিছু করবে না।
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        if (User::role('super_admin')->exists()) {
            $this->command?->info('সুপার এডমিন আগে থেকেই আছে, নতুন তৈরি করা হয়নি।');

            return;
        }

        $password = env('SUPERADMIN_PASSWORD') ?: Str::password(16, symbols: false);

        $user = User::create([
            'name' => env('SUPERADMIN_NAME', 'Super Admin'),
            'email' => env('SUPERADMIN_EMAIL', 'admin@smartisp365.local'),
            'mobile' => env('SUPERADMIN_MOBILE') ?: null,
            'password' => $password,
            'status' => 'active',
        ]);
        $user->assignRole('super_admin');

        $this->command?->warn('সুপার এডমিন তৈরি হয়েছে:');
        $this->command?->line('  লগিন   : '.($user->mobile ?: $user->email));
        if (! env('SUPERADMIN_PASSWORD')) {
            $this->command?->line('  পাসওয়ার্ড: '.$password.'   ← এখনই সংরক্ষণ করুন, লগিন করে পরিবর্তন করুন');
        }
    }
}
