<?php

namespace App\Modules\Btrc\Services;

use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\NetworkSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * syslog এর লগিন/লগআউট → network_sessions এ ঠিক সেকেন্ডে শুরু ও শেষ। রাউটার প্রতি ২ মিনিটে পড়া হয়,
 * তার মাঝে ঢুকে বেরিয়ে গেলে শুধু এখান থেকেই জানা যায়। পরের পড়ায় RouterPoller এই সেশনটাই চালিয়ে নেয় (session_key = syslog)।
 */
class SessionCorrelator
{
    public const KEY = 'syslog';

    /** @param array{event: string, type: string, name: string, ip: ?string, mac: ?string} $event */
    public function apply(int $routerId, array $event, Carbon $at): void
    {
        $open = NetworkSession::where('router_id', $routerId)->where('type', $event['type'])->where('name', $event['name'])->whereNull('ended_at')->orderByDesc('id')->get();
        if ($event['event'] === 'logout') {
            $ids = $open->filter(fn ($s) => ! $event['ip'] || $s->ip === $event['ip'])->modelKeys();
            if ($ids) {
                NetworkSession::whereIn('id', $ids)->update(['ended_at' => $at, 'last_seen_at' => $at]);
                $this->offline($open->pluck('customer_service_id')->filter()->unique()->all());
            }

            return;
        }

        if ($open->contains('ip', $event['ip'])) {
            return; // আগেই জানা
        }
        [$service, $voucher] = $this->owner($routerId, $event);
        if ($event['type'] === 'dhcp' && ! $service) {
            return; // কাস্টমারের ডিভাইস নয়
        }
        NetworkSession::create([
            'router_id' => $routerId, 'customer_service_id' => $service?->id, 'hotspot_voucher_id' => $voucher?->id, 'type' => $event['type'], 'name' => mb_substr($event['name'], 0, 100),
            'ip' => $event['ip'], 'mac' => $event['mac'], 'session_key' => $event['type'] === 'dhcp' ? 'lease' : self::KEY, 'started_at' => $at, 'last_seen_at' => $at,
        ]);
        if ($service) {
            DB::table('customer_services')->where('id', $service->id)->update(['is_online' => true, 'last_online_at' => $at, 'last_ip' => $event['ip']] + ($event['mac'] ? ['last_mac' => $event['mac']] : []));
        }
    }

    private function owner(int $routerId, array $event): array
    {
        $services = CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->where('connection_type', $event['type']);
        $service = $event['type'] === 'dhcp'
            ? $services->where('router_id', $routerId)->where('mac_address', $event['name'])->first(['id'])
            : $services->where('username', $event['name'])->first(['id']);

        return [$service, ! $service && $event['type'] === 'hotspot' ? HotspotVoucher::where('code', $event['name'])->first(['id']) : null];
    }

    private function offline(array $ids): void
    {
        DB::table('customer_services')->whereIn('id', $ids)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('network_sessions')
            ->whereColumn('network_sessions.customer_service_id', 'customer_services.id')->whereNull('network_sessions.ended_at'))->update(['is_online' => false]);
    }
}
