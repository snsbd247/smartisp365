<?php

namespace App\Modules\Monitoring\Console;

use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Models\Router;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\NetworkPort;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** প্রতি ৫ মিনিটে: কতজন লাইনে আর নজরে রাখা পোর্টের মোট গতি (NOC এর ২৪ ঘণ্টার গ্রাফ); ৩০ দিন থাকে */
class NocSample extends Command
{
    private const KEEP_DAYS = 30;

    protected $signature = 'noc:sample';

    protected $description = 'NOC গ্রাফের জন্য অনলাইন সংখ্যা ও ট্রাফিক লেখা';

    public function handle(): int
    {
        DB::table('noc_samples')->where('at', '<', now()->subDays(self::KEEP_DAYS))->delete();
        $devices = NetworkDevice::where('is_active', true)->pluck('id');
        if (! Router::where('is_active', true)->exists() && $devices->isEmpty()) {
            return self::SUCCESS;
        }
        $rows = CustomerService::query()->join('customers', 'customers.id', '=', 'customer_services.customer_id')->whereNotNull('customer_services.router_id')
            ->where('customer_services.status', 'active')->selectRaw('customers.branch_id, SUM(CASE WHEN is_online = 1 THEN 1 ELSE 0 END) AS up, COUNT(*) AS total')->groupBy('customers.branch_id')->get();
        // পুরোনো মান দেখানো ঠিক নয়: ২০ মিনিটের মধ্যে পড়া হয়েছে এমন পোর্ট
        $traffic = NetworkPort::where('watch', true)->whereIn('network_device_id', $devices)->where('counted_at', '>=', now()->subMinutes(20))
            ->selectRaw('SUM(in_bps) AS down, SUM(out_bps) AS up')->first();
        $at = now()->startOfMinute();
        $samples = $rows->whereNotNull('branch_id')->map(fn ($r) => ['branch_id' => $r->branch_id, 'at' => $at, 'online' => (int) $r->up, 'offline' => $r->total - $r->up, 'in_bps' => null, 'out_bps' => null]);
        $samples->push(['branch_id' => null, 'at' => $at, 'online' => (int) $rows->sum('up'), 'offline' => (int) ($rows->sum('total') - $rows->sum('up')),
            'in_bps' => $traffic->down === null ? null : (int) $traffic->down, 'out_bps' => $traffic->up === null ? null : (int) $traffic->up]);
        DB::table('noc_samples')->insert($samples->values()->all());

        return self::SUCCESS;
    }
}
