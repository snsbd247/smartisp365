<?php

namespace App\Modules\Network\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Support\NetworkSettings;
use App\Modules\Payment\Services\GatewaySettings;

/**
 * রাউটারে একবার হাতে চালানোর স্ক্রিপ্ট ও Hotspot লগিন পেজ। Firewall আমরা নিজে বদলাই না — এডমিন দেখে Winbox Terminal এ পেস্ট করেন।
 */
final class RouterScripts
{
    /** @return list<array{key: string, text: string}> */
    public static function all(Router $router, string $base): array
    {
        [$server, $path] = self::address($base);
        $user = preg_replace('/[^A-Za-z0-9_.-]/', '', $router->username) ?: 'smartisp';
        $port = $router->api_port;
        $service = $router->use_ssl ? 'api-ssl' : 'api';
        $unpaid = NetworkSettings::UNPAID;
        $blocked = NetworkSettings::BLOCKED;
        $lan = $router->lan_interface ?: 'LAN-INTERFACE';

        return array_values(array_filter([
            ['key' => 'user', 'text' => <<<RSC
                /user group add name=smartisp policy=read,write,api,test,sensitive,!local,!telnet,!ssh,!ftp,!reboot,!policy,!winbox,!password,!web,!sniff,!romon
                /user add name={$user} group=smartisp address={$server}/32 password="এখানে-পাসওয়ার্ড-দিন"
                /ip service set {$service} disabled=no port={$port} address={$server}/32
                RSC],
            ['key' => 'blocked', 'text' => <<<RSC
                /ip firewall filter add chain=forward src-address-list={$blocked} action=drop comment="sisp: blocked" place-before=0
                RSC],
            ['key' => 'unpaid', 'text' => <<<RSC
                /ip firewall address-list add list=sisp-allowed address={$server} comment="sisp: billing server"
                /ip proxy set enabled=yes port=8089
                /ip proxy access add dst-address={$server} action=allow comment="sisp: billing server"
                # RouterOS v6:
                /ip proxy access add action=deny redirect-to="{$server}{$path}/unpaid" comment="sisp: unpaid"
                # RouterOS v7 (উপরেরটার বদলে):
                # /ip proxy access add action=redirect action-data="{$server}{$path}/unpaid" comment="sisp: unpaid"
                /ip firewall nat add chain=dstnat src-address-list={$unpaid} protocol=tcp dst-port=80 dst-address-list=!sisp-allowed action=redirect to-ports=8089 comment="sisp: unpaid page"
                /ip firewall filter add chain=input src-address-list=!{$unpaid} protocol=tcp dst-port=8089 action=drop comment="sisp: proxy only for unpaid" place-before=0
                /ip firewall filter add chain=forward src-address-list={$unpaid} dst-address-list=!sisp-allowed protocol=!udp action=drop comment="sisp: unpaid" place-before=0
                /ip firewall filter add chain=forward src-address-list={$unpaid} protocol=udp dst-port=!53 action=drop comment="sisp: unpaid" place-before=0
                RSC],
            ['key' => 'hotspot', 'text' => <<<RSC
                /ip hotspot walled-garden ip add action=accept dst-address={$server} comment="sisp: voucher shop"
                RSC.self::paymentHosts()],
            $router->radius() ? ['key' => 'radius', 'text' => self::radius($router, $server)] : null,
            NetworkSettings::get('arp_lock') ? ['key' => 'arp', 'text' => <<<RSC
                /ip dhcp-server set [find] add-arp=yes
                # যে ধরনের interface, শুধু সেটাতেই বসবে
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

    /** চালু গেটওয়ের পেজ লগিনের আগেই খুলতে দেওয়া, না হলে WiFi দিয়ে টাকা দেওয়া যায় না */
    private static function paymentHosts(): string
    {
        $hosts = ['bkash' => ['*.bka.sh', '*.bkash.com'], 'nagad' => ['*.mynagad.com', '*.nagad.com.bd'], 'sslcommerz' => ['*.sslcommerz.com']];
        $lines = '';
        foreach (NetworkSettings::get('voucher_online') ? array_column(GatewaySettings::available(), 'name') : [] as $gateway) {
            foreach ($hosts[$gateway] ?? [] as $host) {
                $lines .= "\n/ip hotspot walled-garden add action=allow dst-host={$host} comment=\"sisp: payment\"";
            }
        }

        return $lines;
    }

    /** রাউটারের Files → hotspot/login.html এর জায়গায় */
    public static function loginPage(Router $router, string $base): string
    {
        [$server, $path] = self::address($base);
        $company = Setting::group('company');
        $name = e($company['name'] ?? config('app.name'));
        $hotline = e($company['hotline'] ?? $company['phone'] ?? '');
        $shop = NetworkSettings::get('voucher_online') ? "<a class=\"buy\" href=\"http://{$server}{$path}/hotspot?router={$router->id}&amp;login=http://\$(server-address)/login\">অনলাইনে কোড কিনুন</a>" : '';

        // $(…) গুলো RouterOS এর নিজের ভেরিয়েবল। HTTP-PAP দিলে পাসওয়ার্ড খোলা যায়, তাই CHAP থাকলে md5.js দিয়ে ঢাকা হয়।
        return <<<HTML
            <!DOCTYPE html>
            <html lang="bn">
            <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>{$name} WiFi</title>
            <style>
            body{font-family:system-ui,"Noto Sans Bengali",sans-serif;background:#eef3f8;margin:0;padding:24px;color:#22303c}
            .box{max-width:360px;margin:32px auto;background:#fff;border-radius:12px;padding:24px;box-shadow:0 2px 12px rgba(0,0,0,.08)}
            h1{font-size:22px;margin:0 0 4px;text-align:center}p{text-align:center;color:#5b6b79;margin:0 0 16px}
            input{width:100%;box-sizing:border-box;padding:12px;font-size:18px;border:1px solid #c5d0da;border-radius:8px;margin-bottom:12px;text-transform:none}
            button,.buy{display:block;width:100%;box-sizing:border-box;padding:12px;font-size:17px;border-radius:8px;border:0;background:#1565c0;color:#fff;text-align:center;text-decoration:none;cursor:pointer}
            .buy{background:#fff;color:#1565c0;border:1px solid #1565c0;margin-top:12px}
            .err{background:#fdecea;color:#b3261e;border-radius:8px;padding:10px;margin-bottom:12px;text-align:center}
            .more{margin-top:16px;text-align:center;font-size:14px}.more a{color:#1565c0}
            </style>
            </head>
            <body>
            $(if chap-id)
            <form name="sendin" action="$(link-login-only)" method="post"><input type="hidden" name="username"><input type="hidden" name="password"><input type="hidden" name="dst" value="$(link-orig)"><input type="hidden" name="popup" value="true"></form>
            <script src="/md5.js"></script>
            $(endif)
            <div class="box">
            <h1>{$name} WiFi</h1>
            <p>ভাউচারের কোড লিখুন</p>
            $(if error)<div class="err">$(error)</div>$(endif)
            <form name="login" action="$(link-login-only)" method="post" onsubmit="return go(this)">
            <input type="hidden" name="dst" value="$(link-orig)"><input type="hidden" name="popup" value="true">
            <input name="username" value="$(username)" placeholder="কোড বা ইউজারনেম" autocomplete="off" autocapitalize="characters" required>
            <div id="pw" style="display:none"><input name="password" type="password" placeholder="পাসওয়ার্ড"></div>
            <button type="submit">কানেক্ট করুন</button>
            </form>
            {$shop}
            <div class="more"><a href="#" onclick="document.getElementById('pw').style.display='block';return false">ইউজারনেম ও পাসওয়ার্ড দিয়ে ঢুকুন</a><br>{$hotline}</div>
            </div>
            <script>
            function go(f){
              var shown=document.getElementById('pw').style.display!=='none';
              var user=f.username.value.trim(),pass=shown?f.password.value:'';
              if(!shown){user=user.toUpperCase();pass=user}
              $(if chap-id)
              document.sendin.username.value=user;
              document.sendin.password.value=hexMD5('$(chap-id)'+pass+'$(chap-challenge)');
              document.sendin.submit();
              return false;
              $(endif)
              f.username.value=user;f.password.value=pass;
              return true;
            }
            // অনলাইনে কোড কেনার পর ওয়েবসাইট এখানে #code=... সহ পাঠায়
            var bought=/^#code=([A-Za-z0-9]{4,30})$/.exec(location.hash);
            if(bought&&!document.querySelector('.err')){
              var f=document.forms['login'];
              f.username.value=bought[1];
              if(go(f))f.submit();
            }
            </script>
            </body>
            </html>

            HTML;
    }

    /** @return array{0: string, 1: string} রাউটার থেকে এই সার্ভারের ঠিকানা ও অ্যাপের path */
    private static function address(string $base): array
    {
        $parts = parse_url($base);

        return [NetworkSettings::get('server_address') ?: ($parts['host'] ?? 'SERVER-IP'), rtrim($parts['path'] ?? '', '/')];
    }
}
