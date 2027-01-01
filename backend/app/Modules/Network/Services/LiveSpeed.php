<?php

namespace App\Modules\Network\Services;

use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterOs\RouterClient;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterOs\RouterException;

/**
 * এক কানেকশনে এখন কত গতি চলছে (bps), কাস্টমারের দিক থেকে।
 * PPPoE হলে অনলাইন থাকলে তার interface এর monitor-traffic, নাহলে simple queue এর rate।
 */
class LiveSpeed
{
    /** রাউটারে পৌঁছাতে এতটুকু সময় (সেকেন্ড) — লাইভ গ্রাফ বলে বেশি অপেক্ষা করা যায় না */
    public const TIMEOUT = 5;

    public function __construct(private RouterConnector $connector) {}

    /**
     * নিরাপদ মোড়ক: বট বা যেকোনো জায়গা থেকে ডাকা যায়, কখনো ব্যতিক্রম ছোঁড়ে না।
     * null = চালু রাউটার বাছা নেই, লাইন অফলাইন, বা রাউটারে পৌঁছানো যায়নি।
     *
     * @return array{up: int, down: int}|null
     */
    public function for(CustomerService $service): ?array
    {
        $router = $this->router($service);
        if (! $router) {
            return null;
        }
        try {
            $client = $this->connector->open($router, self::TIMEOUT);
            $rates = $this->rates($service, $client);
            $client->close();
        } catch (RouterException) {
            return null;
        }

        return $rates === null ? null : ['up' => $rates[0], 'down' => $rates[1]];
    }

    /** এই কানেকশনের চালু রাউটার, না থাকলে null */
    public function router(CustomerService $service): ?Router
    {
        return Router::withoutGlobalScopes()->where('is_active', true)->find($service->router_id);
    }

    /** রাউটার খোলাই আছে এমন অবস্থায় নিচু স্তরের পাঠ: [up, down] bps, অফলাইন হলে null। RouterException ছোঁড়ে। */
    public function rates(CustomerService $service, RouterClient $client): ?array
    {
        if ($service->connection_type === 'pppoe') {
            // অফলাইনে interface টাই থাকে না, তখন রাউটার ভুল দেখায়
            $online = $client->run('/ppp/active/print', ['.proplist' => 'name'], ['name' => (string) $service->username]);
            if (! $online) {
                return null;
            }
            $r = $client->run('/interface/monitor-traffic', ['interface' => "<pppoe-{$online[0]['name']}>", 'once' => ''])[0] ?? [];

            return [(int) ($r['rx-bits-per-second'] ?? 0), (int) ($r['tx-bits-per-second'] ?? 0)];
        }
        $ip = $service->last_ip ?? $service->ip_address;
        $queue = collect($client->run('/queue/simple/print', ['.proplist' => 'target,rate']))->first(fn ($q) => explode('/', $q['target'] ?? '')[0] === $ip);

        return $queue ? array_map(intval(...), explode('/', $queue['rate'] ?? '0/0') + [1 => 0]) : null;
    }
}
