<?php

namespace App\Modules\Network\Services;

use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\Router;
use Illuminate\Support\Facades\Cache;

/**
 * Public IP ছাড়া রাউটার (routers.link = pull): রাউটারের স্ক্রিপ্ট (RouterSetup::pullScript) কয়েক সেকেন্ড পরপর এখানে POST করে।
 * পাঠায়: আগের বারের কাজের ফল (ack) ও মিনিটে একবার কারা চালু আছে আর ইন্টারফেসের RX/TX কাউন্টার (if)। উত্তরে পায় শুধু তথ্যের সারি, কোনো কমান্ড নয়:
 *   a|আইডি|কোড|প্রোফাইল|গতি|সময়|ডাটা|সার্ভার   (যোগ বা বদল)
 *   d|আইডি|কোড                                (মুছে দেওয়া)
 * ফাঁকা ঘর "-"। শুধু Hotspot ভাউচার; PPPoE বা মাসিক ইউজার এভাবে যায় না।
 */
class RouterPull
{
    /** এক উত্তরে এত সারি; RouterOS এর লেখার সীমা ছোট, বাকিগুলো রাউটার সাথে সাথে আবার চায় */
    public const BATCH = 20;

    public function __construct(private RouterPoller $poller, private RouterTraffic $traffic) {}

    public function handle(Router $router, array $input): string
    {
        $this->acknowledge($router, (string) ($input['ack'] ?? ''));
        if (array_key_exists('on', $input)) {
            $this->report($router, $input);
        }

        return $this->lines($router);
    }

    /** "a12,d13,e14": যোগ হয়েছে, মোছা হয়েছে, রাউটার নেয়নি। মাঝখানে অবস্থা বদলে থাকলে pending ই থাকে। */
    private function acknowledge(Router $router, string $ack): void
    {
        preg_match_all('/([ade])(\d{1,18})/', $ack, $m, PREG_SET_ORDER);
        $ids = ['a' => [], 'd' => [], 'e' => []];
        foreach (array_slice($m, 0, self::BATCH * 2) as [, $type, $id]) {
            $ids[$type][] = (int) $id;
        }
        $vouchers = fn (array $list) => HotspotVoucher::where('router_id', $router->id)->where('sync_status', 'pending')->whereIn('id', $list);
        if ($ids['a']) {
            $vouchers($ids['a'])->whereIn('status', HotspotVoucher::USABLE)->update(['sync_status' => 'synced', 'sync_error' => null]);
        }
        if ($ids['d']) {
            $vouchers($ids['d'])->whereNotIn('status', HotspotVoucher::USABLE)->update(['sync_status' => 'synced', 'sync_error' => null]);
        }
        if ($ids['e']) {
            $vouchers($ids['e'])->update(['sync_status' => 'failed', 'sync_error' => 'রাউটার নেয়নি: প্যাকেজের MikroTik প্রোফাইল ও Hotspot সার্ভারের নাম রাউটারে আছে কি না দেখুন']);
        }
    }

    /** মিনিটে একবার: কারা চালু (user,mac,ip,uptime,in,out,id;…) ও রাউটারের অবস্থা; তালিকা বড় হলে কয়েক ভাগে (more=1) */
    private function report(Router $router, array $input): void
    {
        $key = "network.pull:{$router->id}";
        $list = Cache::pull($key, '').(string) $input['on'];
        if (! empty($input['more'])) {
            Cache::put($key, mb_substr($list, 0, 2_000_000), 120);

            return;
        }
        $rows = [];
        foreach (array_filter(explode(';', $list)) as $row) {
            $f = explode(',', $row);
            if (count($f) === 7 && $f[0] !== '') {
                $rows[] = ['user' => $f[0], 'mac-address' => $f[1], 'address' => $f[2], 'uptime' => $f[3], 'bytes-in' => $f[4], 'bytes-out' => $f[5], '.id' => $f[6]];
            }
        }
        if (isset($input['u'])) {
            $this->restore($router, (int) $input['u']);
        }
        $this->interfaces($router, (string) ($input['if'] ?? ''));
        $text = fn (string $k, int $max = 100) => isset($input[$k]) && is_string($input[$k]) && $input[$k] !== '' ? mb_substr(mb_scrub($input[$k]), 0, $max) : null;
        $this->poller->received($router, $rows, [
            'ros_version' => $text('v', 50), 'model' => $text('b'), 'uptime' => $text('up', 50), 'identity' => $text('n'), 'serial' => $text('sn', 50),
            'cpu_load' => min(100, (int) $text('c')), 'memory_free' => (int) $text('mf', 15), 'memory_total' => (int) $text('mt', 15),
        ]);
    }

    /**
     * ইন্টারফেসের কাউন্টার: "নাম,ধরন,rx,tx,বন্ধ,চালু;…" — গ্রাফের জন্য পোলিংয়ের মতোই জমা হয়।
     * পাবলিক আইপি ছাড়া রাউটারেও তাই RX/TX গ্রাফ পাওয়া যায়।
     */
    private function interfaces(Router $router, string $text): void
    {
        $rows = [];
        foreach (array_filter(explode(';', $text)) as $row) {
            $f = explode(',', $row);
            if (count($f) !== 6 || $f[0] === '' || str_starts_with($f[0], '<pppoe-') || ! ctype_digit($f[2]) || ! ctype_digit($f[3])) {
                continue;
            }
            $rows[] = [
                'name' => mb_substr(mb_scrub($f[0]), 0, 64),
                'type' => mb_substr(mb_scrub($f[1]), 0, 30),
                'enabled' => $f[4] !== 'true',
                'running' => $f[5] === 'true',
                'rx_byte' => (int) $f[2],
                'tx_byte' => (int) $f[3],
            ];
        }
        if ($rows) {
            $this->traffic->store($router, array_slice($rows, 0, 60));
        }
    }

    /** রাউটার রিসেট হলে বা কোডগুলো কেউ মুছে দিলে সবগুলো আবার পাঠানো */
    private function restore(Router $router, int $count): void
    {
        $vouchers = HotspotVoucher::where('router_id', $router->id)->where('sync_status', 'synced')->whereIn('status', HotspotVoucher::USABLE);
        if ($vouchers->count() > $count) {
            $vouchers->update(['sync_status' => 'pending']);
        }
    }

    private function lines(Router $router): string
    {
        if (! $router->controls()) {
            return '';
        }
        $clean = fn (?string $v) => ($v = preg_replace('/[|\r\n]/', '', (string) $v)) === '' ? '-' : $v;
        $lines = '';
        foreach (HotspotVoucher::with('package')->where('router_id', $router->id)->where('sync_status', 'pending')->orderByDesc('sale_id')->orderBy('id')->limit(self::BATCH)->get() as $v) {
            if (! in_array($v->status, HotspotVoucher::USABLE, true)) {
                $lines .= "d|{$v->id}|{$clean($v->code)}\n";

                continue;
            }
            $attrs = MikrotikDriver::voucherLimits($v->package);
            $own = trim((string) $v->package->mikrotik_profile);
            $lines .= implode('|', ['a', $v->id, $clean($v->code), $clean($own ?: "sisp-{$v->package_id}"), $own ? '-' : MikrotikDriver::rate($v->package),
                $attrs['limit-uptime'], $clean($attrs['limit-bytes-total'] ?? null), $clean($router->hotspot_server)])."\n";
        }

        return $lines;
    }
}
