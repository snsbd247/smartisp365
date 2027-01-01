<?php

namespace App\Modules\Network\Services;

use App\Modules\Network\Models\Router;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Hotspot এর কমান্ড ফাইল: Winbox → New Terminal এ এক লাইন (command) পেস্ট করলে রাউটার নিজে এনে চালায়, বা Files এ দিয়ে /import।
 * RouterOS 6.45+ ও 7। পুরো ফাইল পেস্ট করা যায়, কিন্তু v6 এর Terminal লম্বা লেখা খুব ধীরে নেয়।
 * একটা { } ব্লক, তাই শুরুর যাচাইয়ে আটকালে কিছুই বদলায় না। যা বানায় সবকিছুর নাম বা comment "sisp-hotspot", তাই আবার চালালে
 * দুবার বসে না আর আলাদা করে মোছা যায়। ভেতরে শুধু ASCII, আর "?" নেই (v6 এর Terminal এ "?" মানে সাহায্য)।
 */
final class RouterSetup
{
    public const NAME = 'sisp-hotspot';

    public const PULL_SECONDS = 10;

    public const LINK_MINUTES = 60;

    /** @param  array{wan: string, port: string, network: string}  $setup */
    public static function install(Router $router, string $base, array $setup): string
    {
        [$gateway, $network, $bits, $from, $to] = self::range($setup['network']);
        $name = self::NAME;
        $title = Str::ascii(preg_replace('/[^\pL\pN ._-]/u', '', $router->name)) ?: "Router {$router->id}";
        $wan = self::quote($setup['wan']);
        $port = self::quote($setup['port']);
        $access = $router->pulls() ? self::pullSetup($router, $base) : self::apiSetup($router, $base);
        $garden = self::garden($base);
        $files = '';
        $pages = HotspotPages::files($router, $base);
        $url = RouterScripts::url($base)."/api/v1/router/hotspot/{$router->id}";
        foreach (array_keys($pages) as $file) {
            $files .= "\n  :do {/tool fetch url=\"{$url}/{$file}\" dst-path=(\$sDir . \"/{$file}\")} on-error={:set sMissing (\$sMissing . \" {$file}\")}";
        }

        return <<<RSC
            # Smart ISP 365: Hotspot setup for {$title}
            # RouterOS 6.45+ and 7. Upload to Files, then in New Terminal: /import FILE-NAME
            {
            :local sWan {$wan}
            :local sPort {$port}
            # ---- 1. checks (nothing is changed if a check fails) ----
            :if ([:len [/interface find name=\$sWan]] = 0) do={:put "STOP: internet port \$sWan not found on this router"; :error "STOP: internet port \$sWan not found on this router"}
            :if ([:len [/interface find name=\$sPort]] = 0) do={:put "STOP: hotspot port \$sPort not found on this router"; :error "STOP: hotspot port \$sPort not found on this router"}
            :if (\$sWan = \$sPort) do={:put "STOP: internet port and hotspot port are the same"; :error "STOP: internet port and hotspot port are the same"}
            :if ([:len [/interface bridge port find interface=\$sPort]] > 0) do={:put "STOP: \$sPort is inside a bridge. Use the bridge name, or take the port out of the bridge first"; :error "STOP: \$sPort is inside a bridge. Use the bridge name, or take the port out of the bridge first"}
            :foreach x in=[/ip hotspot find interface=\$sPort] do={:if ([/ip hotspot get \$x name] != "{$name}") do={:put "STOP: another hotspot is already running on \$sPort"; :error "STOP: another hotspot is already running on \$sPort"}}
            :foreach x in=[/ip dhcp-server find interface=\$sPort] do={:if ([/ip dhcp-server get \$x name] != "{$name}") do={:put "STOP: another DHCP server is already running on \$sPort"; :error "STOP: another DHCP server is already running on \$sPort"}}
            :foreach x in=[/ip address find network={$network}] do={:if ([/ip address get \$x comment] != "{$name}") do={:put "STOP: {$network}/{$bits} is already used on this router. Choose another IP range"; :error "STOP: {$network}/{$bits} is already used on this router. Choose another IP range"}}
            # ---- 2. backup before the first change ----
            :local sRoot ""
            :if ([:len [/file find name="flash"]] > 0) do={:set sRoot "flash/"}
            :if ([:len [/file find name=(\$sRoot . "before-sisp.backup")]] = 0) do={
              /system backup save name=(\$sRoot . "before-sisp") dont-encrypt=yes
              /export file=(\$sRoot . "before-sisp")
            }
            # ---- 3. IP, DHCP, DNS, NAT ----
            /ip hotspot remove [find name="{$name}"]
            /ip dhcp-server remove [find name="{$name}"]
            /ip dhcp-server network remove [find comment="{$name}"]
            /ip pool remove [find name="{$name}"]
            /ip address remove [find comment="{$name}"]
            /ip address add address={$gateway}/{$bits} interface=\$sPort comment="{$name}"
            /ip pool add name="{$name}" ranges={$from}-{$to}
            /ip dhcp-server network add address={$network}/{$bits} gateway={$gateway} dns-server={$gateway} comment="{$name}"
            /ip dhcp-server add name="{$name}" interface=\$sPort address-pool="{$name}" lease-time=1h disabled=no
            :if (([:len [/ip dns get servers]] = 0) && ([:len [/ip dns get dynamic-servers]] = 0)) do={/ip dns set servers=8.8.8.8,1.1.1.1}
            /ip firewall filter remove [find comment="{$name}"]
            /ip firewall nat remove [find comment="{$name}"]
            /ip firewall nat add chain=srcnat src-address={$network}/{$bits} out-interface=\$sWan action=masquerade comment="{$name}"
            # DNS opens for WiFi users only, not for the internet side
            :if ([/ip dns get allow-remote-requests] = false) do={
              /ip firewall filter add chain=input in-interface=\$sWan protocol=udp dst-port=53 action=drop comment="{$name} dns"
              /ip firewall filter add chain=input in-interface=\$sWan protocol=tcp dst-port=53 action=drop comment="{$name} dns"
              /ip dns set allow-remote-requests=yes
            }
            # speed limit does not work on fasttracked traffic: WiFi users skip it
            :local sFast [/ip firewall filter find action=fasttrack-connection dynamic=no]
            :if ([:len \$sFast] > 0) do={
              /ip firewall filter add chain=forward src-address={$network}/{$bits} connection-state=established,related action=accept comment="{$name}" place-before=(\$sFast->0)
              /ip firewall filter add chain=forward dst-address={$network}/{$bits} connection-state=established,related action=accept comment="{$name}" place-before=(\$sFast->0)
            }
            # ---- 4. hotspot ----
            :local sDir (\$sRoot . "{$name}")
            :if ([:len [/ip hotspot profile find name="{$name}"]] = 0) do={/ip hotspot profile add name="{$name}"}
            /ip hotspot profile set [find name="{$name}"] hotspot-address={$gateway} html-directory=\$sDir login-by=cookie,http-chap,mac-cookie http-cookie-lifetime=3d use-radius=no
            /ip hotspot add name="{$name}" interface=\$sPort address-pool="{$name}" profile="{$name}" addresses-per-mac=2 disabled=no
            /ip hotspot walled-garden remove [find comment="{$name}"]
            /ip hotspot walled-garden ip remove [find comment="{$name}"]
            {$garden}
            # ---- 5. connection with the software ----
            {$access}
            # ---- 6. login page ----
            :local sMissing ""
            :local sWait 0
            :while ((\$sWait < 15) && ([:len [/file find name=(\$sDir . "/login.html")]] = 0)) do={:delay 1s; :set sWait (\$sWait + 1)}{$files}
            :if ([:len \$sMissing] > 0) do={:put ("Login page not downloaded:" . \$sMissing . ". Upload the ZIP files to the folder " . \$sDir . " by hand")}
            :put "DONE: Smart ISP 365 hotspot is ready on \$sPort ({$network}/{$bits})"
            }

            RSC;
    }

    /** Terminal এ পেস্ট করার এক লাইন; ফাইলে রাউটারের গোপন key থাকে, তাই লিংক অল্প সময়ের আর চালানো শেষে ফাইলও মোছা হয় */
    public static function command(string $install, string $base): string
    {
        $token = Str::random(40);
        Cache::put(self::cacheKey($token), Crypt::encryptString($install), now()->addMinutes(self::LINK_MINUTES));
        $url = RouterScripts::url($base)."/api/v1/router/setup/{$token}";

        return "/tool fetch url=\"{$url}\" dst-path=sisp-setup.rsc; :delay 1s; /import file-name=sisp-setup.rsc; /file remove sisp-setup.rsc";
    }

    /** লিংকের ফাইল; মেয়াদ শেষ বা ভুল হলে null */
    public static function byToken(string $token): ?string
    {
        $text = Cache::get(self::cacheKey($token));

        return is_string($text) ? Crypt::decryptString($text) : null;
    }

    private static function cacheKey(string $token): string
    {
        return 'network.setup:'.hash('sha256', $token);
    }

    /** সব মুছে আগের অবস্থায়; DNS এর সুইচ আমরা চালু করে থাকলে ("… dns" নিয়ম আছে) তবেই বন্ধ */
    public static function remove(): string
    {
        $name = self::NAME;

        return <<<RSC
            # Smart ISP 365: remove the hotspot setup
            {
            /system scheduler remove [find name="sisp-pull"]
            /system script remove [find name="sisp-pull"]
            /ip hotspot active remove [find server="{$name}"]
            /ip hotspot remove [find name="{$name}"]
            /ip hotspot user remove [find comment~"^sisp-voucher:"]
            /ip hotspot walled-garden remove [find comment="{$name}"]
            /ip hotspot walled-garden ip remove [find comment="{$name}"]
            /ip hotspot profile remove [find name="{$name}"]
            /ip dhcp-server remove [find name="{$name}"]
            /ip dhcp-server network remove [find comment="{$name}"]
            /ip pool remove [find name="{$name}"]
            /ip address remove [find comment="{$name}"]
            /ip firewall nat remove [find comment="{$name}"]
            /ip firewall filter remove [find comment="{$name}"]
            :if ([:len [/ip firewall filter find comment="{$name} dns"]] > 0) do={
              /ip dns set allow-remote-requests=no
              /ip firewall filter remove [find comment="{$name} dns"]
            }
            :put "DONE: Smart ISP 365 hotspot removed"
            }

            RSC;
    }

    /** লগিনের আগেই কোড কেনার ও টাকা দেওয়ার পেজ */
    private static function garden(string $base): string
    {
        $name = self::NAME;
        $host = RouterScripts::address($base)[0];
        $match = filter_var($host, FILTER_VALIDATE_IP) ? 'dst-address' : 'dst-host';
        $lines = ["/ip hotspot walled-garden ip add action=accept {$match}={$host} comment=\"{$name}\""];
        foreach (RouterScripts::paymentHosts() as $payment) {
            $lines[] = "/ip hotspot walled-garden add action=allow dst-host={$payment} comment=\"{$name}\"";
        }

        return implode("\n", $lines);
    }

    /** সার্ভার রাউটারে ঢোকে: আলাদা ইউজার ও API; আগে থেকে চালু API এর সীমা থাকলে তাতে সার্ভারের IP যোগ */
    private static function apiSetup(Router $router, string $base): string
    {
        $name = self::NAME;
        $user = self::quote($router->username);
        $password = self::quote((string) $router->password);
        $service = $router->use_ssl ? 'api-ssl' : 'api';
        $ip = RouterScripts::serverIp($base);
        $address = $ip ? " address={$ip}/32" : '';
        $source = $ip ? " src-address={$ip}" : '';
        $lines = [
            ':if ([:len [/user group find name=smartisp]] = 0) do={/user group add name=smartisp policy=read,write,api,test,sensitive,!local,!telnet,!ssh,!ftp,!reboot,!policy,!winbox,!password,!web,!sniff,!romon}',
            ":if ([:len [/user find name={$user}]] = 0) do={/user add name={$user} group=smartisp password={$password}{$address} comment=\"{$name}\"}",
            "/user set [find name={$user} comment=\"{$name}\"] password={$password}{$address}",
            ":if ([/ip service get {$service} disabled] = true) do={/ip service set {$service} disabled=no port={$router->api_port}{$address}}",
            ":if ([/ip service get {$service} port] != {$router->api_port}) do={:put (\"CHECK: API port here is \" . [/ip service get {$service} port] . \", but the software uses {$router->api_port}\")}",
            ':local sRules [/ip firewall filter find chain=input dynamic=no]',
            ":if ([:len \$sRules] > 0) do={/ip firewall filter add chain=input{$source} protocol=tcp dst-port={$router->api_port} action=accept comment=\"{$name}\" place-before=(\$sRules->0)}",
        ];

        return implode("\n", $lines);
    }

    private static function pullSetup(Router $router, string $base): string
    {
        $source = self::quote(self::pullScript(RouterScripts::url($base).'/api/v1/router/pull', $router->pullKey()));
        $seconds = self::PULL_SECONDS;

        return implode("\n", [
            '/system scheduler remove [find name="sisp-pull"]',
            '/system script remove [find name="sisp-pull"]',
            "/system script add name=\"sisp-pull\" policy=read,write,test,policy source={$source}",
            "/system scheduler add name=\"sisp-pull\" interval={$seconds}s policy=read,write,test,policy on-event=\"/system script run sisp-pull\"",
            ':global sispTurn',
            ':set sispTurn 0', // সাথে সাথে পুরো খবর যায়, তাই কোডও সাথে সাথে আসে
            ':do {/system script run sisp-pull} on-error={}',
        ]);
    }

    /**
     * রাউটারের ভেতরে প্রতি কয়েক সেকেন্ডে চলে: সার্ভার থেকে সারি আনে (RouterPull), ভাউচার বসায় বা মোছে, ফল জানায়।
     * সার্ভারের উত্তর কমান্ড হিসেবে চালানো হয় না, শুধু ঘরগুলো পড়া হয়।
     */
    public static function pullScript(string $url, string $key): string
    {
        return <<<RSC
            :global sispTurn
            :if ([:typeof \$sispTurn] != "num") do={:set sispTurn 0}
            :if ([:len [/system script job find script="sisp-pull"]] < 2) do={
            :local vUrl "{$url}"
            :local vKey "key={$key}"
            :local vBody \$vKey
            :if ((\$sispTurn % 6) = 0) do={
            :local vOn ""
            :local vN 0
            :foreach a in=[/ip hotspot active find] do={
            :do {
            :set vOn (\$vOn . [/ip hotspot active get \$a user] . "," . [/ip hotspot active get \$a mac-address] . "," . [/ip hotspot active get \$a address] . "," . [/ip hotspot active get \$a uptime] . "," . [/ip hotspot active get \$a bytes-in] . "," . [/ip hotspot active get \$a bytes-out] . "," . \$a . ";")
            :set vN (\$vN + 1)
            } on-error={}
            :if (\$vN = 50) do={
            :do {/tool fetch url=\$vUrl http-method=post http-data=(\$vKey . "&more=1&on=" . \$vOn) output=none} on-error={}
            :set vOn ""
            :set vN 0
            }
            }
            :local vIf ""
            :local vC 0
            :foreach f in=[/interface find] do={
            :if (\$vC < 40) do={
            :do {
            :set vIf (\$vIf . [/interface get \$f name] . "," . [/interface get \$f type] . "," . [/interface get \$f rx-byte] . "," . [/interface get \$f tx-byte] . "," . [/interface get \$f disabled] . "," . [/interface get \$f running] . ";")
            :set vC (\$vC + 1)
            } on-error={}
            }
            }
            :local vSn ""
            :do {:set vSn [/system routerboard get serial-number]} on-error={}
            :set vBody (\$vKey . "&if=" . \$vIf . "&on=" . \$vOn . "&u=" . [:len [/ip hotspot user find comment~"^sisp-voucher:"]] . "&v=" . [/system resource get version] . "&b=" . [/system resource get board-name] . "&up=" . [/system resource get uptime] . "&c=" . [/system resource get cpu-load] . "&mf=" . [/system resource get free-memory] . "&mt=" . [/system resource get total-memory] . "&sn=" . \$vSn . "&n=" . [/system identity get name])
            }
            :set sispTurn (\$sispTurn + 1)
            :local vGo true
            :local vI 0
            :while (\$vGo && (\$vI < 40)) do={
            :set vI (\$vI + 1)
            :set vGo false
            :local vData ""
            :do {:set vData ([/tool fetch url=\$vUrl http-method=post http-data=\$vBody output=user as-value]->"data")} on-error={}
            :local vAck ""
            :while ([:len \$vData] > 0) do={
            :local vEnd [:find \$vData "\\n"]
            :if ([:typeof \$vEnd] != "num") do={:set vEnd [:len \$vData]}
            :local vLine ([:pick \$vData 0 \$vEnd] . "|")
            :set vData [:pick \$vData (\$vEnd + 1) [:len \$vData]]
            :local vF [:toarray ""]
            :while ([:len \$vLine] > 0) do={
            :local vBar [:find \$vLine "|"]
            :set vF (\$vF , [:pick \$vLine 0 \$vBar])
            :set vLine [:pick \$vLine (\$vBar + 1) [:len \$vLine]]
            }
            :local vOp (\$vF->0)
            :local vId (\$vF->1)
            :local vCode (\$vF->2)
            :if (\$vOp = "a") do={
            :do {
            :local vProf (\$vF->3)
            :local vRate (\$vF->4)
            :if (\$vRate != "-") do={
            :if ([:len [/ip hotspot user profile find name=\$vProf]] = 0) do={/ip hotspot user profile add name=\$vProf shared-users=1 rate-limit=\$vRate}
            :if ([/ip hotspot user profile get [find name=\$vProf] rate-limit] != \$vRate) do={/ip hotspot user profile set [find name=\$vProf] rate-limit=\$vRate}
            }
            :if ([:len [/ip hotspot user find name=\$vCode]] = 0) do={/ip hotspot user add name=\$vCode password=\$vCode profile=\$vProf}
            :local vUser [/ip hotspot user find name=\$vCode]
            /ip hotspot user set \$vUser password=\$vCode profile=\$vProf limit-uptime=(\$vF->5) comment=("sisp-voucher:" . \$vId)
            :if ((\$vF->6) != "-") do={/ip hotspot user set \$vUser limit-bytes-total=(\$vF->6)}
            :if ((\$vF->7) != "-") do={/ip hotspot user set \$vUser server=(\$vF->7)}
            :set vAck (\$vAck . "a" . \$vId . ",")
            } on-error={:set vAck (\$vAck . "e" . \$vId . ",")}
            }
            :if (\$vOp = "d") do={
            :do {
            /ip hotspot user remove [find name=\$vCode]
            /ip hotspot active remove [find user=\$vCode]
            /ip hotspot cookie remove [find user=\$vCode]
            :set vAck (\$vAck . "d" . \$vId . ",")
            } on-error={}
            }
            }
            :if ([:len \$vAck] > 0) do={
            :set vGo true
            :set vBody (\$vKey . "&ack=" . \$vAck)
            }
            }
            }
            RSC;
    }

    /** @return array{0: string, 1: string, 2: int, 3: string, 4: string} গেটওয়ে, নেটওয়ার্ক, prefix, প্রথম ও শেষ IP */
    public static function range(string $cidr): array
    {
        [$ip, $bits] = explode('/', $cidr) + [1 => '24'];
        $start = ip2long($ip) & (-1 << (32 - (int) $bits));
        $end = $start + (1 << (32 - (int) $bits)) - 2;

        return [long2ip($start + 1), long2ip($start), (int) $bits, long2ip($start + 10), long2ip($end)];
    }

    /** RouterOS এর লেখা: \ " $ আর নতুন লাইন এস্কেপ */
    private static function quote(string $text): string
    {
        return '"'.strtr(str_replace("\r\n", "\n", $text), ['\\' => '\\\\', '"' => '\\"', '$' => '\\$', "\n" => '\\n', '?' => '\\?']).'"';
    }
}
