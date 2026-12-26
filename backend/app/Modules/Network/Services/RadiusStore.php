<?php

namespace App\Modules\Network\Services;

use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterOs\RouterException;
use App\Modules\Network\Support\NetworkSettings;
use Illuminate\Support\Facades\DB;

/**
 * FreeRADIUS এর টেবিলে ইউজার লেখা (radcheck, radreply, radusergroup, nas)। FreeRADIUS প্রতি লগিনে এগুলো পড়ে।
 * PPPoE র পাসওয়ার্ড NT hash হিসেবে (MS-CHAP ও PAP চলে, CHAP নয়)। Hotspot CHAP ব্যবহার করে বলে সেখানে খোলা রাখতে হয়।
 */
final class RadiusStore
{
    /** এগুলো বদলালে লাইন কাটতে হয় না, পরের লগিনে কার্যকর হয় */
    private const QUIET = ['NT-Password', 'Cleartext-Password', 'Acct-Interim-Interval', 'Mikrotik-Group'];

    /** @return array{reconnect: bool, existed: bool} */
    public static function put(CustomerService $service): array
    {
        $on = $service->status === 'active';
        $settings = NetworkSettings::all();
        $unpaid = ! $on && $settings['suspend_mode'] === 'redirect' && $service->status === 'suspended' && $service->connection_type === 'pppoe';
        $check = $service->connection_type === 'pppoe'
            ? ['NT-Password' => [':=', '0x'.self::nt((string) $service->password)]]
            : ['Cleartext-Password' => [':=', (string) $service->password]];
        if (! $on && ! $unpaid) {
            $check['Auth-Type'] = [':=', 'Reject'];
        }
        if ($settings['mac_lock'] && $service->mac_address) {
            $check['Calling-Station-Id'] = ['==', strtoupper($service->mac_address)];
        }
        $reply = [
            'Mikrotik-Rate-Limit' => $unpaid ? '512k/512k' : MikrotikDriver::rate($service->package),
            'Mikrotik-Address-List' => $unpaid ? NetworkSettings::UNPAID : null,
            'Mikrotik-Group' => $unpaid ? null : $service->package->mikrotik_profile,
            'Framed-IP-Address' => $service->connection_type === 'pppoe' ? $service->ip_address : null,
            'Acct-Interim-Interval' => '300',
        ];

        return self::write((string) $service->username, $check, $reply, $service->package->radius_group);
    }

    public static function voucher(HotspotVoucher $voucher): void
    {
        $package = $voucher->package;
        $bytes = (int) $package->data_limit_mb * 1048576;
        self::write($voucher->code, ['Cleartext-Password' => [':=', $voucher->code]], [
            'Mikrotik-Rate-Limit' => MikrotikDriver::rate($package),
            'Mikrotik-Group' => $package->mikrotik_profile,
            // মেয়াদ সফটওয়্যার গোনে; সার্ভার বন্ধ থাকলেও যেন এর বেশি না চলে
            'Session-Timeout' => (string) ($package->validity * ($package->validity_unit === 'hour' ? 3600 : 86400)),
            'Mikrotik-Total-Limit' => $bytes ? (string) ($bytes % 4294967296) : null,
            'Mikrotik-Total-Limit-Gigawords' => $bytes >= 4294967296 ? (string) intdiv($bytes, 4294967296) : null,
            'Acct-Interim-Interval' => '300',
        ], $package->radius_group);
    }

    /** এই নাম আর কোনো RADIUS রাউটারের কানেকশনে না থাকলে মোছা (রাউটার বদলালে একই নাম থেকে যায়) */
    public static function forget(string $username): void
    {
        $used = CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->where('username', $username)
            ->whereIn('router_id', Router::withoutGlobalScopes()->withoutTrashed()->where('auth', 'radius')->select('id'))->exists();
        if (! $used) {
            foreach (['radcheck', 'radreply', 'radusergroup'] as $table) {
                DB::table($table)->where('username', $username)->delete();
            }
        }
    }

    /** রাউটারকে FreeRADIUS এর চেনা তালিকায় রাখা; বদলালে radius.sh এর cron FreeRADIUS আবার চালু করে */
    public static function nas(Router $router): void
    {
        $name = "sisp-{$router->id}";
        if ($router->trashed() || ! $router->is_active || ! $router->radius()) {
            DB::table('nas')->where('shortname', $name)->delete();

            return;
        }
        DB::table('nas')->updateOrInsert(['shortname' => $name], ['nasname' => $router->host, 'type' => 'mikrotik', 'secret' => $router->radius_secret, 'description' => mb_substr($router->name, 0, 200)]);
    }

    public static function nt(string $password): string
    {
        return strtoupper(hash('md4', mb_convert_encoding($password, 'UTF-16LE', 'UTF-8')));
    }

    private static function write(string $username, array $check, array $reply, ?string $group): array
    {
        if (mb_strlen($username) > 64) {
            throw new RouterException('RADIUS এ ইউজারনেম ৬৪ অক্ষরের বেশি হতে পারে না');
        }
        $rows = ['radcheck' => [], 'radreply' => []];
        foreach ($check as $attribute => [$op, $value]) {
            $rows['radcheck'][] = ['username' => $username, 'attribute' => $attribute, 'op' => $op, 'value' => $value];
        }
        foreach (array_filter($reply, fn ($v) => $v !== null && $v !== '') as $attribute => $value) {
            $rows['radreply'][] = ['username' => $username, 'attribute' => $attribute, 'op' => ':=', 'value' => $value];
        }
        $existed = false;
        $changed = [];
        DB::transaction(function () use ($username, $rows, $group, &$changed, &$existed) {
            foreach ($rows as $table => $new) {
                $old = DB::table($table)->where('username', $username)->orderBy('id')->get(['username', 'attribute', 'op', 'value'])->map(fn ($r) => (array) $r)->all();
                $existed = $existed || $old;
                if ($old !== $new) {
                    [$a, $b] = [array_column($old, 'value', 'attribute'), array_column($new, 'value', 'attribute')];
                    array_push($changed, ...array_keys(array_diff_assoc($a, $b) + array_diff_assoc($b, $a)));
                    DB::table($table)->where('username', $username)->delete();
                    DB::table($table)->insert($new);
                }
            }
            DB::table('radusergroup')->where('username', $username)->delete();
            if ($group) {
                DB::table('radusergroup')->insert(['username' => $username, 'groupname' => $group, 'priority' => 1]);
            }
        });

        return ['reconnect' => $existed && array_diff($changed, self::QUIET) !== [], 'existed' => (bool) $existed];
    }
}
