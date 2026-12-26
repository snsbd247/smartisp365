<?php

namespace App\Modules\Core\Support;

/**
 * Studio প্যানেলের অনুমতির তালিকা (architecture.md §১১)।
 * নতুন মডিউল বানালে এখানে গ্রুপ যোগ করে `php artisan db:seed --class=RoleSeeder` চালাতে হবে।
 * UI তে নাম আসে frontend/src/i18n এর `perm.<group>.<action>` থেকে।
 * নিয়ম: `x.manage`, `x.collect`, `x.search` বা `x.approve` থাকলে `x.view` ও থাকবে (normalize())।
 */
final class Permissions
{
    public const GROUPS = [
        'customers' => ['customers.view', 'customers.manage'],
        'kyc' => ['kyc.view', 'kyc.manage'],
        'packages' => ['packages.view', 'packages.manage'],
        'billing' => ['billing.view', 'billing.collect', 'billing.manage', 'billing.approve'],
        'resellers' => ['resellers.view', 'resellers.manage'],
        'settings' => ['settings.view', 'settings.manage'],
        'branches' => ['branches.view', 'branches.manage'],
        'users' => ['users.view', 'users.manage'],
        'audit' => ['audit.view'],
        'reports' => ['reports.view'],
        'tickets' => ['tickets.view', 'tickets.manage'],
        'sms' => ['sms.view', 'sms.send'],
        'portal' => ['portal.manage'],
        'inventory' => ['inventory.view', 'inventory.manage'],
        'accounts' => ['accounts.view', 'accounts.manage', 'accounts.approve'],
        'network' => ['network.view', 'network.manage'],
        'field' => ['field.view', 'field.manage'],
        'outages' => ['outages.view', 'outages.manage'],
        'gis' => ['gis.view', 'gis.manage'],
        'hrm' => ['hrm.view', 'hrm.manage'],
        'payroll' => ['payroll.view', 'payroll.manage', 'payroll.approve'],
        'cms' => ['cms.view', 'cms.manage'],
        'btrc' => ['btrc.view', 'btrc.search', 'btrc.manage'],
        'backup' => ['backup.view', 'backup.manage'],
        'health' => ['health.view', 'health.manage'],
    ];

    /**
     * রোলের ডিফল্ট অনুমতি ('*' = সব)। শুধু নতুন অনুমতি প্রথমবার তৈরির সময় দেওয়া হয়,
     * তাই পরে UI থেকে বদলানো অনুমতি seeder আবার চালালেও নষ্ট হয় না।
     * super_admin এখানে নেই — Gate::before তাকে সব অনুমতি দেয়।
     */
    public const DEFAULTS = [
        'admin' => ['*'],
        'manager' => ['settings.view', 'branches.view', 'branches.manage', 'users.view', 'customers.view', 'customers.manage', 'kyc.view', 'kyc.manage',
            'packages.view', 'packages.manage', 'billing.view', 'billing.collect', 'billing.manage', 'resellers.view', 'resellers.manage', 'reports.view',
            'tickets.view', 'tickets.manage', 'sms.view', 'sms.send', 'portal.manage', 'inventory.view', 'inventory.manage', 'accounts.view', 'network.view', 'network.manage',
            'field.view', 'field.manage', 'outages.view', 'outages.manage', 'gis.view', 'gis.manage', 'hrm.view', 'hrm.manage', 'cms.view', 'cms.manage'],
        'accountant' => ['branches.view', 'customers.view', 'packages.view', 'billing.view', 'billing.collect', 'billing.manage', 'resellers.view', 'resellers.manage', 'reports.view',
            'inventory.view', 'inventory.manage', 'accounts.view', 'accounts.manage', 'hrm.view', 'payroll.view', 'payroll.manage'],
        'support' => ['branches.view', 'customers.view', 'customers.manage', 'packages.view', 'billing.view', 'tickets.view', 'tickets.manage', 'sms.view', 'inventory.view', 'network.view',
            'field.view', 'field.manage', 'outages.view', 'outages.manage', 'gis.view', 'gis.manage'],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    public static function normalize(array $names): array
    {
        foreach ($names as $name) {
            $view = preg_replace('/\.(manage|collect|approve|send|search)$/', '.view', $name);
            if ($view !== $name && in_array($view, self::all(), true)) {
                $names[] = $view;
            }
        }

        return array_values(array_unique($names));
    }
}
