<?php

namespace App\Modules\Btrc\Services;

use App\Modules\Btrc\Models\LogSource;
use App\Modules\Btrc\Support\BtrcSettings;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterOs\RouterClient;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterOs\RouterException;
use App\Modules\Network\Support\NetworkSettings;
use App\Modules\Olt\Models\NetworkDevice;

/** কোন ডিভাইস লগ পাঠাবে, আর MikroTik এ সেই সেটিং বসানো */
class SourceService
{
    /** রাউটারে আমাদের বানানো logging action এর নাম */
    public const ACTION = 'sisplog';

    /** এগুলোর লগ আসে; "!account" যাতে একই লাইন দুইবার না আসে */
    private const TOPICS = ['critical', 'error', 'warning', 'account', 'hotspot,info,!account', 'dhcp,info', 'system,info,!account'];

    public function __construct(private RouterConnector $connector) {}

    /** রাউটার ও OLT/switch এর তালিকা থেকে নতুনগুলো যোগ; নাম মেলানো */
    public function sync(): int
    {
        $added = 0;
        foreach ([[Router::class, 'router_id'], [NetworkDevice::class, 'network_device_id']] as [$model, $column]) {
            $have = LogSource::whereNotNull($column)->get()->keyBy($column);
            foreach ($model::withoutGlobalScopes()->whereNull('deleted_at')->where('is_active', true)->get(['id', 'name', 'host']) as $device) {
                if ($source = $have->get($device->id)) {
                    $source->name === $device->name ?: $source->update(['name' => $device->name]);

                    continue;
                }
                $ip = filter_var($device->host, FILTER_VALIDATE_IP) ?: gethostbyname($device->host);
                if (filter_var($ip, FILTER_VALIDATE_IP) && ! LogSource::where('ip', $ip)->exists()) {
                    LogSource::create([$column => $device->id, 'name' => $device->name, 'ip' => $ip, 'expects_nat' => $column === 'router_id']);
                    $added++;
                }
            }
        }

        return $added;
    }

    public static function server(): ?string
    {
        $address = BtrcSettings::get('server_address') ?: NetworkSettings::get('server_address');

        return filter_var($address, FILTER_VALIDATE_IP) ? $address : null;
    }

    /** Job থেকে: রাউটারে syslog ও Traffic Flow বসানো। শুধু আলাদা হলে লেখে; অন্য কারও সেটিং বদলায় না। */
    public function configure(LogSource $source): void
    {
        $router = $source->router;
        try {
            if (! $router?->controls()) {
                throw new RouterException('রাউটার "শুধু দেখা" মোডে আছে। স্ক্রিপ্ট হাতে চালান, অথবা নিয়ন্ত্রণ চালু করুন।');
            }
            $server = self::server() ?? throw new RouterException('এই সার্ভারের IP সেটিংসে দিন');
            $client = $this->connector->open($router);
            try {
                $this->syslog($client, $server);
                $this->flow($client, $server, $source->expects_nat);
            } finally {
                $client->close();
            }
            $result = ['config_status' => 'done', 'config_error' => null];
        } catch (RouterException $e) {
            $result = ['config_status' => 'failed', 'config_error' => mb_substr($e->getMessage(), 0, 300)];
        }
        $source->forceFill($result + ['config_at' => now()])->saveQuietly();
    }

    private function syslog(RouterClient $client, string $server): void
    {
        $want = ['target' => 'remote', 'remote' => $server, 'remote-port' => (string) BtrcSettings::get('syslog_port')];
        $action = $client->run('/system/logging/action/print', [], ['name' => self::ACTION])[0] ?? null;
        if (! $action) {
            $client->run('/system/logging/action/add', ['name' => self::ACTION] + $want);
        } elseif ($change = array_diff_assoc($want, $action)) {
            $client->run('/system/logging/action/set', ['.id' => $action['.id']] + $change);
        }
        $rules = array_column($client->run('/system/logging/print', [], ['action' => self::ACTION]), 'topics');
        foreach (array_diff(self::TOPICS, $rules) as $topics) {
            $client->run('/system/logging/add', ['topics' => $topics, 'action' => self::ACTION]);
        }
    }

    private function flow(RouterClient $client, string $server, bool $nat): void
    {
        $port = (string) BtrcSettings::get('flow_port');
        $targets = $client->run('/ip/traffic-flow/target/print', [], ['dst-address' => $server]);
        $mine = collect($targets)->first(fn ($t) => ($t['port'] ?? '') === $port);
        if (! $nat) {
            if ($mine) {
                $client->run('/ip/traffic-flow/target/remove', ['.id' => $mine['.id']]);
            }

            return;
        }
        $flow = $client->run('/ip/traffic-flow/print')[0] ?? [];
        if (($flow['enabled'] ?? '') !== 'true') {
            // আগে থেকে চালু থাকলে তার সেটিং বদলানো হয় না
            $client->run('/ip/traffic-flow/set', ['enabled' => 'yes', 'interfaces' => 'all', 'active-flow-timeout' => '1m', 'inactive-flow-timeout' => '15s']);
        }
        if (! $mine) {
            $client->run('/ip/traffic-flow/target/add', ['dst-address' => $server, 'port' => $port, 'version' => 'ipfix']);
        } elseif (($mine['version'] ?? '') !== 'ipfix') {
            $client->run('/ip/traffic-flow/target/set', ['.id' => $mine['.id'], 'version' => 'ipfix']);
        }
    }

    /** "শুধু দেখা" রাউটারে হাতে চালানোর জন্য */
    public static function script(bool $nat): string
    {
        $server = self::server() ?? 'SERVER-IP';
        $lines = ['/system logging action add name='.self::ACTION." target=remote remote={$server} remote-port=".BtrcSettings::get('syslog_port')];
        foreach (self::TOPICS as $topics) {
            $lines[] = "/system logging add topics={$topics} action=".self::ACTION;
        }
        if ($nat) {
            $lines[] = '/ip traffic-flow set enabled=yes interfaces=all active-flow-timeout=1m inactive-flow-timeout=15s';
            $lines[] = "/ip traffic-flow target add dst-address={$server} port=".BtrcSettings::get('flow_port').' version=ipfix';
        }

        return implode("\n", $lines);
    }
}
