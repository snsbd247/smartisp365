<?php

namespace App\Modules\Network\Console;

use App\Modules\Btrc\Services\SessionCorrelator;
use App\Modules\Network\Models\NetworkSession;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RadiusServer;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** scheduler প্রতি মিনিটে: radacct থেকে সেশনের ঠিক শুরু ও শেষ, আর FreeRADIUS চালু আছে কি না */
class RadiusSync extends Command
{
    private const KEEP_DAYS = 30;

    protected $signature = 'radius:sync';

    protected $description = 'RADIUS এর হিসাব (accounting) সেশনের তালিকায় তোলা';

    public function handle(SessionCorrelator $sessions, RadiusServer $server, AlertCenter $alerts): int
    {
        $routers = Router::withoutGlobalScopes()->withoutTrashed()->where('auth', 'radius')->where('is_active', true)->pluck('id', 'host');
        if ($routers->isEmpty()) {
            $alerts->resolve('radius:down');

            return self::SUCCESS;
        }
        $server->alive()
            ? $alerts->resolve('radius:down')
            : $alerts->raise('radius:down', 'radius_down', Alert::CRITICAL, 'RADIUS সার্ভার সাড়া দিচ্ছে না, নতুন করে কেউ লগিন করতে পারবে না');

        $done = 0;
        DB::table('radacct')->whereNotNull('acctstarttime')->where(fn ($q) => $q->where('sync_state', 0)->orWhere(fn ($w) => $w->where('sync_state', 1)->whereNotNull('acctstoptime')))
            ->orderBy('radacctid')->limit(5000)->get()->each(function ($r) use ($routers, $sessions, &$done) {
                if ($router = $routers[$r->nasipaddress] ?? null) {
                    $this->record($router, $r, $sessions);
                    $done++;
                }
                DB::table('radacct')->where('radacctid', $r->radacctid)->update(['sync_state' => $r->acctstoptime ? 2 : 1]);
            });
        if (now()->minute === 0) {
            // শেষ জানা যায়নি (রাউটার হঠাৎ বন্ধ) এমন সারিও; সেশনের আসল রেকর্ড network_sessions এ থাকে
            DB::table('radacct')->where('sync_state', '>', 0)->whereRaw('COALESCE(acctstoptime, acctupdatetime, acctstarttime) < ?', [now()->subDays(self::KEEP_DAYS)])->limit(20000)->delete();
            DB::table('radpostauth')->where('authdate', '<', now()->subDays(self::KEEP_DAYS))->limit(20000)->delete();
        }
        $this->line("সেশন {$done}");

        return self::SUCCESS;
    }

    private function record(int $router, object $r, SessionCorrelator $sessions): void
    {
        $start = Carbon::parse($r->acctstarttime);
        $event = ['type' => $r->framedprotocol === 'PPP' ? 'pppoe' : 'hotspot', 'name' => $r->username, 'ip' => $r->framedipaddress ?: null,
            'mac' => preg_match('/^([0-9A-F]{2}[:-]){5}[0-9A-F]{2}$/i', $r->callingstationid) ? strtoupper(str_replace('-', ':', $r->callingstationid)) : null];
        $same = fn () => NetworkSession::where('router_id', $router)->where('type', $event['type'])->where('name', $event['name'])->where('ip', $event['ip'])
            ->whereBetween('started_at', [$start->copy()->subMinutes(3), $start->copy()->addMinutes(3)]);
        if ((int) $r->sync_state === 0 && ! $same()->exists()) { // রাউটার পড়ার সময় আগেই উঠে থাকতে পারে
            $sessions->apply($router, ['event' => 'login'] + $event, $start);
        }
        if ($r->acctstoptime) {
            $stop = Carbon::parse($r->acctstoptime);
            $sessions->apply($router, ['event' => 'logout'] + $event, $stop);
            $same()->where('bytes_up', 0)->where('bytes_down', 0)->update(['bytes_up' => (int) $r->acctinputoctets, 'bytes_down' => (int) $r->acctoutputoctets]);
        }
    }
}
