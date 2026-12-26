<?php

namespace App\Modules\Demo\Support;

use App\Modules\Network\Models\Router;
use App\Modules\Olt\Models\NetworkDevice;
use Illuminate\Support\Facades\DB;

/** নিয়মিত চেকের সময় ডেমো ডিভাইসে সংযোগ না করে শুধু "এইমাত্র দেখা" রাখা, যাতে পেজগুলো চালু নেটওয়ার্কের মতো দেখায় */
final class DemoDevices
{
    /** @return bool ডেমো রাউটার হলে true (আর কিছু করতে হবে না) */
    public static function router(Router $router): bool
    {
        if (! Demo::device($router->host)) {
            return false;
        }
        if ($router->status === 'online') {
            $router->forceFill(['last_seen_at' => now(), 'last_checked_at' => now(), 'usage_at' => now(), 'cpu_load' => random_int(6, 32)])->saveQuietly();
            DB::table('network_sessions')->where('router_id', $router->id)->whereNull('ended_at')->update([
                'last_seen_at' => now(), 'bytes_down' => DB::raw('bytes_down + '.random_int(5, 60) * 1000000), 'bytes_up' => DB::raw('bytes_up + '.random_int(1, 6) * 1000000),
            ]);
        } else {
            $router->forceFill(['last_checked_at' => now()])->saveQuietly();
        }

        return true;
    }

    public static function device(NetworkDevice $device): bool
    {
        if (! Demo::device($device->host)) {
            return false;
        }
        $online = $device->status === 'online';
        $device->forceFill(['last_checked_at' => now()] + ($online ? ['last_seen_at' => now(), 'ports_at' => now()] + ($device->type === 'olt' ? ['onu_at' => now()] : []) : []))->saveQuietly();
        if ($online) {
            foreach ($device->ports()->where('oper_up', true)->get() as $port) {
                $wave = 0.55 + 0.35 * sin((now()->hour + now()->minute / 60 - 15) / 24 * 2 * M_PI) + random_int(-4, 4) / 100; // রাত ৯টার দিকে বেশি
                $top = ($port->speed_mbps ?: 1000) * ($port->watch ? 450000 : 90000);
                $port->update(['counted_at' => now(), 'in_bps' => (int) ($top * $wave), 'out_bps' => (int) ($top * $wave * 0.14)]);
            }
        }

        return true;
    }

    /** ডেমো রাউটারের অপেক্ষমাণ কাজ: রাউটারে কিছু না লিখে "হয়ে গেছে" ধরা */
    public static function synced(Router $router): bool
    {
        if (! Demo::device($router->host)) {
            return false;
        }
        $done = ['sync_status' => $router->controls() ? 'synced' : 'skipped', 'sync_error' => null];
        DB::table('customer_services')->where('router_id', $router->id)->where('sync_status', 'pending')->update($done + ['last_synced_at' => now()]);
        DB::table('hotspot_vouchers')->where('router_id', $router->id)->where('sync_status', 'pending')->update($done);

        return true;
    }
}
