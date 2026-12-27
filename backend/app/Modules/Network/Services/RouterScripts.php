<?php

namespace App\Modules\Network\Services;

use App\Modules\Network\Models\Router;
use App\Modules\Network\Support\NetworkSettings;
use App\Modules\Payment\Services\GatewaySettings;

/**
 * রাউটারে একবার হাতে চালানোর স্ক্রিপ্ট; ভেতরে সব ইংরেজি, রাউটার বাংলা নেয় না (Hotspot এর পুরো সেটআপ: RouterSetup)। Firewall আমরা নিজে বদলাই না — এডমিন দেখে Winbox Terminal এ পেস্ট করেন।
 */
final class RouterScripts
{
    /** @return list<array{key: string, text: string}> */
    public static function all(Router $router, string $base): array
    {
        [$server, $path] = self::address($base);
        $only = ($ip = self::serverIp($base)) ? " address={$ip}/32" : '';
        $user = preg_replace('/[^A-Za-z0-9_.-]/', '', (string) $router->username) ?: 'smartisp';
        $port = $router->api_port;
        $service = $router->use_ssl ? 'api-ssl' : 'api';
        $unpaid = NetworkSettings::UNPAID;
        $blocked = NetworkSettings::BLOCKED;
        $match = filter_var($server, FILTER_VALIDATE_IP) ? 'dst-address' : 'dst-host';
        $lan = $router->lan_interface ?: 'LAN-INTERFACE';

        return array_values(array_filter([
            $router->pulls() ? null : ['key' => 'user', 'text' => <<<RSC
                /user group add name=smartisp policy=read,write,api,test,sensitive,!local,!telnet,!ssh,!ftp,!reboot,!policy,!winbox,!password,!web,!sniff,!romon
                /user add name={$user} group=smartisp{$only} password="YOUR-PASSWORD"
                /ip service set {$service} disabled=no port={$port}{$only}
                RSC],
            ['key' => 'blocked', 'text' => <<<RSC
                /ip firewall filter add chain=forward src-address-list={$blocked} action=drop comment="sisp: blocked" place-before=0
                RSC],
            ['key' => 'unpaid', 'text' => <<<RSC
                /ip firewall address-list add list=sisp-allowed address={$server} comment="sisp: billing server"
                /ip proxy set enabled=yes port=8089
                /ip proxy access add {$match}={$server} action=allow comment="sisp: billing server"
                # RouterOS v6:
                /ip proxy access add action=deny redirect-to="{$server}{$path}/unpaid" comment="sisp: unpaid"
                # RouterOS v7 (use this instead of the line above):
                # /ip proxy access add action=redirect action-data="{$server}{$path}/unpaid" comment="sisp: unpaid"
                /ip firewall nat add chain=dstnat src-address-list={$unpaid} protocol=tcp dst-port=80 dst-address-list=!sisp-allowed action=redirect to-ports=8089 comment="sisp: unpaid page"
                /ip firewall filter add chain=input src-address-list=!{$unpaid} protocol=tcp dst-port=8089 action=drop comment="sisp: proxy only for unpaid" place-before=0
                /ip firewall filter add chain=forward src-address-list={$unpaid} dst-address-list=!sisp-allowed protocol=!udp action=drop comment="sisp: unpaid" place-before=0
                /ip firewall filter add chain=forward src-address-list={$unpaid} protocol=udp dst-port=!53 action=drop comment="sisp: unpaid" place-before=0
                RSC],
            ['key' => 'hotspot', 'text' => implode("\n", ["/ip hotspot walled-garden ip add action=accept {$match}={$server} comment=\"sisp: voucher shop\"",
                ...array_map(fn ($host) => "/ip hotspot walled-garden add action=allow dst-host={$host} comment=\"sisp: payment\"", self::paymentHosts())])],
            $router->radius() ? ['key' => 'radius', 'text' => self::radius($router, $server)] : null,
            NetworkSettings::get('arp_lock') ? ['key' => 'arp', 'text' => <<<RSC
                /ip dhcp-server set [find] add-arp=yes
                # only the line matching the interface type applies
                /interface ethernet set [find name="{$lan}"] arp=reply-only
                /interface bridge set [find name="{$lan}"] arp=reply-only
                /interface vlan set [find name="{$lan}"] arp=reply-only
                RSC] : null,
        ]));
    }

    /** PPPoE তে CHAP বন্ধ: পাসওয়ার্ড NT hash এ রাখা, CHAP এ খোলা পাসওয়ার্ড লাগে */
    private static function radius(Router $router, string $server): string
    {
        $source = filter_var($router->host, FILTER_VALIDATE_IP) ? " src-address={$router->host}" : '';

        return <<<RSC
            /radius remove [find comment="sisp"]
            /radius add service=ppp,hotspot address={$server} secret="{$router->radius_secret}"{$source} timeout=3s comment="sisp"
            /ppp aaa set use-radius=yes accounting=yes interim-update=5m
            /ppp profile set [find name="{$router->ppp_base_profile}"] only-one=yes
            /interface pppoe-server server set [find] authentication=mschap2,mschap1,pap
            /ip hotspot profile set [find] use-radius=yes radius-accounting=yes radius-interim-update=5m
            RSC;
    }

    /**
     * চালু গেটওয়ের পেজ লগিনের আগেই খুলতে দেওয়া, না হলে WiFi দিয়ে টাকা দেওয়া যায় না।
     *
     * @return list<string>
     */
    public static function paymentHosts(): array
    {
        $hosts = ['bkash' => ['*.bka.sh', '*.bkash.com'], 'nagad' => ['*.mynagad.com', '*.nagad.com.bd'], 'sslcommerz' => ['*.sslcommerz.com']];

        return NetworkSettings::get('voucher_online') ? collect(GatewaySettings::available())->flatMap(fn ($g) => $hosts[$g['name']] ?? [])->all() : [];
    }

    /** রাউটার ও WiFi এর কাস্টমার যে ঠিকানায় এই সফটওয়্যার পায়, যেমন https://smartispapp.com */
    public static function url(string $base): string
    {
        $address = NetworkSettings::get('server_address');
        $parts = parse_url($base);
        if (! $address || $address === ($parts['host'] ?? null)) {
            return rtrim($base, '/');
        }

        return "http://{$address}".rtrim($parts['path'] ?? '', '/');
    }

    /** /user ও API এর সীমায় IP লাগে, ডোমেইন চলে না; না জানা গেলে null */
    public static function serverIp(string $base): ?string
    {
        $host = self::address($base)[0];

        return filter_var(filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host), FILTER_VALIDATE_IP) ?: null;
    }

    /** @return array{0: string, 1: string} রাউটার থেকে এই সার্ভারের ঠিকানা ও অ্যাপের path */
    public static function address(string $base): array
    {
        $parts = parse_url($base);

        return [preg_replace('/:\d+$/', '', (string) NetworkSettings::get('server_address')) ?: ($parts['host'] ?? 'SERVER-IP'), rtrim($parts['path'] ?? '', '/')];
    }
}
