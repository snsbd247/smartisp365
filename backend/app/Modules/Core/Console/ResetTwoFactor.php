<?php

namespace App\Modules\Core\Console;

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use Illuminate\Console\Command;

/**
 * ফোন হারালে 2FA রিসেট। সুপার এডমিনের জন্য এটাই একমাত্র উপায়;
 * অন্যদের Studio → সেটিংস → ইউজার থেকেও করা যায়।
 */
class ResetTwoFactor extends Command
{
    protected $signature = 'user:reset-two-factor {login : ইউজারের মোবাইল নম্বর বা ইমেইল}';

    protected $description = 'একজন ইউজারের 2FA বন্ধ করে; বাধ্যতামূলক রোলে পরের লগিনেই আবার চালু করতে হবে';

    public function handle(): int
    {
        $login = trim((string) $this->argument('login'));
        $user = User::where('mobile', $login)->orWhere('email', $login)->first();

        if (! $user) {
            $this->error('এই মোবাইল বা ইমেইলের কোনো ইউজার নেই');

            return self::FAILURE;
        }
        if (! $user->two_factor_enabled) {
            $this->info("{$user->name} এর 2FA আগে থেকেই বন্ধ");

            return self::SUCCESS;
        }
        if (! $this->confirm("{$user->name} ({$user->mobile}) এর 2FA রিসেট করবেন?")) {
            $this->line('কিছু বদলানো হয়নি');

            return self::FAILURE;
        }

        $user->forceFill(['two_factor_secret' => null, 'two_factor_enabled' => false])->saveQuietly();
        AuditLogger::log('two_factor_reset', $user, [], ['via' => 'console']);
        $this->info('2FA রিসেট হয়েছে। লগিনের পর নতুন করে QR কোড স্ক্যান করতে হবে।');

        return self::SUCCESS;
    }
}
