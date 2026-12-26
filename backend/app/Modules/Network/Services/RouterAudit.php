<?php

namespace App\Modules\Network\Services;

use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Support\NetworkSettings;

/** PPPoE audit: রাউটারের ইউজার আর সফটওয়্যারের কানেকশন মেলানো (শুধু পড়ে) */
class RouterAudit
{
    /** software_only: রাউটারে নেই · router_only: সফটওয়্যারে নেই · running: সফটওয়্যারে বন্ধ, রাউটারে চালু · stopped: উল্টোটা · profile / password: আলাদা · unlinked: মিলেছে, রাউটার বাছা নেই */
    public const KINDS = ['running', 'router_only', 'software_only', 'stopped', 'profile', 'password', 'unlinked'];

    public function __construct(private RouterConnector $connector) {}

    /** @return array{router_users: int, software_users: int, matched: int, rows: list<array>} */
    public function run(Router $router): array
    {
        $secrets = $this->secrets($router);
        $services = CustomerService::with(['customer:id,code,name,mobile,status', 'package:id,name,mikrotik_profile'])->where('connection_type', 'pppoe')->whereNotNull('username')
            ->where(fn ($q) => $q->where('router_id', $router->id)->orWhereNull('router_id'))->get()->keyBy(fn ($s) => mb_strtolower($s->username));
        // অন্য রাউটারের (বা এই ইউজার দেখতে পায় না এমন) কানেকশন "সফটওয়্যারে নেই" নয়
        $known = CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->whereNotNull('username')->pluck('username')->mapWithKeys(fn ($u) => [mb_strtolower($u) => true]);

        $rows = [];
        $matched = 0;
        foreach ($secrets as $key => $secret) {
            $s = $services->get($key);
            if (! $s) {
                if (! $known->has($key)) {
                    $rows[] = $this->row('router_only', $secret);
                }

                continue;
            }
            $matched++;
            $unpaid = $secret['profile'] === NetworkSettings::UNPAID;
            $running = ! $secret['disabled'] && ! $unpaid;
            $kind = match (true) {
                $running && $s->status !== 'active' => 'running',
                ! $running && $s->status === 'active' => 'stopped',
                $running && $secret['profile'] !== ($s->package->mikrotik_profile ?: "sisp-{$s->package_id}") => 'profile',
                $secret['password'] !== null && $secret['password'] !== (string) $s->password => 'password',
                $s->router_id === null => 'unlinked',
                default => null,
            };
            if ($kind) {
                $rows[] = $this->row($kind, $secret, $s);
            }
        }
        foreach ($services as $key => $s) {
            if (! isset($secrets[$key]) && $s->router_id === $router->id && $s->status !== 'disabled' && ! ($s->router_state['radius'] ?? false)) {
                $rows[] = $this->row('software_only', null, $s);
            }
        }
        usort($rows, fn ($a, $b) => array_search($a['kind'], self::KINDS) <=> array_search($b['kind'], self::KINDS) ?: strcmp($a['name'], $b['name']));

        return ['router_users' => count($secrets), 'software_users' => $services->where('router_id', $router->id)->count(), 'matched' => $matched, 'rows' => $rows];
    }

    /** @return array<string, array{name: string, password: ?string, profile: string, disabled: bool, ip: ?string, mac: ?string, comment: ?string, last_seen: ?string}> */
    public function secrets(Router $router): array
    {
        $client = $this->connector->open($router, 30);
        $rows = $client->run('/ppp/secret/print', ['.proplist' => 'name,password,service,profile,disabled,remote-address,caller-id,comment,last-logged-out']);
        $client->close();
        $list = [];
        foreach ($rows as $r) {
            if (! in_array($r['service'] ?? 'any', ['any', 'pppoe'], true)) {
                continue;
            }
            $list[mb_strtolower($r['name'])] = [
                'name' => $r['name'], 'password' => ($r['password'] ?? '') !== '' ? $r['password'] : null, 'profile' => $r['profile'] ?? 'default',
                'disabled' => ($r['disabled'] ?? 'false') === 'true', 'ip' => filter_var($r['remote-address'] ?? '', FILTER_VALIDATE_IP) ?: null,
                'mac' => preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/i', $r['caller-id'] ?? '') ? strtoupper($r['caller-id']) : null,
                'comment' => self::utf8($r['comment'] ?? '') ?: null, 'last_seen' => $r['last-logged-out'] ?? null,
            ];
        }

        return $list;
    }

    private function row(string $kind, ?array $secret, ?CustomerService $s = null): array
    {
        return [
            'key' => $s ? "s{$s->id}" : "r{$secret['name']}", 'kind' => $kind, 'name' => $s?->username ?? $secret['name'],
            'router' => $secret ? ['profile' => $secret['profile'], 'disabled' => $secret['disabled'], 'comment' => $secret['comment'], 'last_seen' => $secret['last_seen']] : null,
            'service' => $s ? ['id' => $s->id, 'status' => $s->status, 'package' => $s->package->name, 'linked' => $s->router_id !== null] : null,
            'customer' => $s?->customer?->only(['id', 'code', 'name', 'mobile']),
        ];
    }

    /** Winbox এ লেখা comment অনেক সময় UTF-8 নয় */
    private static function utf8(string $text): string
    {
        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }
}
