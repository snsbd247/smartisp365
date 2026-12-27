<?php

namespace App\Modules\Network\Services;

use App\Modules\Customer\Models\CustomerService;
use App\Modules\Demo\Support\DemoDevices;
use App\Modules\Network\Jobs\SyncRouter;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\IpAssignment;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterOs\RouterException;
use App\Modules\Network\Services\RouterOs\RouterUnreachable;
use App\Modules\Package\Models\Package;
use Illuminate\Support\Facades\DB;

/**
 * কানেকশন বা ভাউচারে কিছু বদলালে "রাউটারে পাঠাতে হবে" (pending) চিহ্ন পড়ে, আর রাউটার প্রতি একটা Job এক সংযোগে সবগুলো পাঠায়।
 * রাউটার বন্ধ থাকলে pending ই থাকে, চালু হলে PollRouter আবার Job দেয়।
 */
class RouterSync
{
    /** এগুলো বদলালে রাউটারে জানাতে হয় */
    private const WATCH = ['package_id', 'connection_type', 'username', 'password', 'ip_address', 'mac_address', 'status', 'router_id'];

    public function __construct(private RouterConnector $connector) {}

    /** AppServiceProvider থেকে একবার */
    public static function listen(): void
    {
        CustomerService::saving(function (CustomerService $s) {
            if (($s->router_id || $s->getOriginal('router_id')) && $s->isDirty(self::WATCH)) {
                $s->sync_status = 'pending';
                $s->sync_error = null;
            }
        });
        CustomerService::saved(function (CustomerService $s) {
            if ($s->wasRecentlyCreated || $s->wasChanged(['ip_address', 'mac_address', 'connection_type', 'status'])) {
                self::trackIp($s);
            }
            if ($s->sync_status === 'pending') {
                self::dispatch($s->router_id ?? $s->router_state['router_id'] ?? null);
            }
        });
        CustomerService::deleted(function (CustomerService $s) {
            self::trackIp($s);
            if ($s->router_state) {
                CustomerService::withoutGlobalScopes()->whereKey($s->id)->update(['sync_status' => 'pending']);
                self::dispatch($s->router_state['router_id']);
            }
        });
        Package::updated(function (Package $p) {
            if ($p->wasChanged(['download_kbps', 'upload_kbps', 'mikrotik_profile', 'data_limit_mb', 'radius_group'])) {
                self::markPending(CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->where('package_id', $p->id));
            }
        });
    }

    /** একসাথে অনেকগুলো; @return int কয়টা */
    public static function markPending($query): int
    {
        $query->whereNotNull('router_id');
        $routers = (clone $query)->distinct()->pluck('router_id');
        $count = $query->update(['sync_status' => 'pending', 'sync_error' => null]);
        $routers->each(fn ($id) => self::dispatch($id));

        return $count;
    }

    public static function dispatch(?int $routerId): void
    {
        if ($routerId) {
            DB::afterCommit(fn () => SyncRouter::dispatch($routerId));
        }
    }

    /** এক রাউটারের সব pending কাজ @return array{done: int, failed: int} */
    public function run(Router $router): array
    {
        $result = ['done' => 0, 'failed' => 0];
        if (DemoDevices::synced($router)) {
            return $result;
        }
        // নতুন রাউটারে যাওয়া কানেকশনের কাজ পুরোনো রাউটারেও আছে (আগের নাম মোছা); সেটা নতুনটার Job ই করে
        $services = CustomerService::withoutGlobalScopes()->with('package')->where('sync_status', 'pending')
            ->where(fn ($q) => $q->where('router_id', $router->id)->orWhere(fn ($w) => $w->whereNull('router_id')->where('router_state->router_id', $router->id)));
        $vouchers = HotspotVoucher::with('package')->where('sync_status', 'pending')->where('router_id', $router->id);
        if ($router->pulls() && $router->controls()) { // ভাউচার রাউটার নিজে নেয় (RouterPull); বাকি কানেকশন এভাবে যায় না
            $services->update(['sync_status' => 'skipped', 'sync_error' => null]);

            return $result;
        }
        if (! $router->controls()) {
            $services->update(['sync_status' => 'skipped', 'sync_error' => null]);
            $vouchers->update(['sync_status' => 'skipped', 'sync_error' => null]);

            return $result;
        }
        if (! $services->exists() && ! $vouchers->exists()) {
            return $result;
        }
        $client = $this->connector->open($router);
        try {
            $driver = new MikrotikDriver($router, $client);
            $services->chunkById(200, function ($rows) use ($router, $driver, &$result) {
                foreach ($rows as $service) {
                    $ok = $this->attempt(fn () => $this->service($router, $driver, $service),
                        fn (array $save) => CustomerService::withoutGlobalScopes()->whereKey($service->id)->where($service->only(['updated_at', 'status', 'package_id', 'router_id', 'username']))->update($save)); // মাঝখানে আবার বদলালে pending থাকে
                    $result[$ok ? 'done' : 'failed']++;
                }
            });
            $vouchers->chunkById(200, function ($rows) use ($driver, &$result) {
                foreach ($rows as $voucher) {
                    $ok = $this->attempt(fn () => $driver->voucher($voucher), fn (array $save) => HotspotVoucher::whereKey($voucher->id)->update($save));
                    $result[$ok ? 'done' : 'failed']++;
                }
            });
        } finally {
            $client->close();
        }

        return $result;
    }

    /** @return array ডাটাবেসে রাখার ঘর */
    private function service(Router $router, MikrotikDriver $driver, CustomerService $service): array
    {
        $old = $service->router_state;
        $gone = $service->trashed() || $service->router_id === null
            || ($service->username === null && in_array($service->connection_type, ['pppoe', 'hotspot'], true));
        $state = $gone ? null : $driver->apply($service) + ['router_id' => $router->id];

        if ($old && ($gone || $old['router_id'] !== $router->id || $old['type'] !== $state['type'] || $old['key'] !== $state['key'])) {
            if ($old['router_id'] === $router->id) {
                $driver->remove($old, $service->id);
                if (! $gone) {
                    $state = $driver->apply($service) + ['router_id' => $router->id]; // remove() queue ও তালিকাও মোছে
                }
            } elseif ($other = Router::withoutGlobalScopes()->withoutTrashed()->find($old['router_id'])) {
                $this->removeFrom($other, $old, $service->id);
            }
        }

        return ['router_state' => $state ? json_encode($state) : null, 'sync_status' => $state ? 'synced' : null, 'last_synced_at' => now()];
    }

    private function removeFrom(Router $router, array $state, int $serviceId): void
    {
        if ($state['radius'] ?? false) { // রাউটার বন্ধ বা "শুধু দেখা" হলেও আর লগিন করতে পারবে না
            RadiusStore::forget($state['key']);
        }
        if (! $router->controls()) {
            return;
        }
        try {
            $client = $this->connector->open($router);
            (new MikrotikDriver($router, $client))->remove($state, $serviceId);
            $client->close();
        } catch (RouterUnreachable) {
            throw new RouterException("আগের রাউটার ({$router->name}) বন্ধ, সেখান থেকে মোছা যায়নি"); // বাকি কানেকশনের কাজ যেন না থামে
        }
    }

    /** একটার ভুলে বাকিগুলো থামে না; সংযোগ কেটে গেলে পুরোটা থামে, বাকিগুলো pending থাকে */
    private function attempt(callable $work, callable $save): bool
    {
        try {
            $fields = $work();
            $save((is_array($fields) ? $fields : ['sync_status' => 'synced']) + ['sync_error' => null]);

            return true;
        } catch (RouterUnreachable $e) {
            $save(['sync_error' => mb_substr($e->getMessage(), 0, 300)]);
            throw $e;
        } catch (RouterException $e) {
            $save(['sync_status' => 'failed', 'sync_error' => mb_substr($e->getMessage(), 0, 300)]);

            return false;
        }
    }

    /** নির্দিষ্ট IP এর ইতিহাস: বদলালে আগেরটা শেষ, নতুনটা শুরু */
    public static function trackIp(CustomerService $s): void
    {
        $ip = $s->trashed() || $s->status === 'disabled' ? null : $s->ip_address;
        $current = IpAssignment::where('customer_service_id', $s->id)->whereNull('assigned_to')->first();
        if ($current?->ip_address === $ip && $current?->mac_address === ($ip ? $s->mac_address : null) && ($current?->source ?? null) === ($ip ? $s->connection_type : null)) {
            return;
        }
        $current?->update(['assigned_to' => now()]);
        if ($ip) {
            IpAssignment::create(['customer_service_id' => $s->id, 'ip_address' => $ip, 'mac_address' => $s->mac_address, 'source' => $s->connection_type, 'assigned_from' => now()]);
        }
    }
}
