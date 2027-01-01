<?php

namespace App\Modules\Olt\Support;

/**
 * OLT এর Telnet কমান্ড: ONU authorize (নতুন ONU বসানো), deregister (মুছে দেওয়া) ও VLAN/প্রোফাইল।
 * SNMP দিয়ে এগুলো হয় না, তাই OLT এর নিজের কমান্ড লাইনে পাঠাতে হয় (architecture.md §৭ ড)।
 *
 * কমান্ডগুলো নির্মাতার ডকুমেন্ট থেকে নেওয়া, আসল OLT তে যাচাই হয়নি — তাই প্রতিটা OLT এ
 * নিজের মতো বদলানো যায় (`network_devices.cli_commands`) আর পাঠানোর আগে দেখে নেওয়া যায়।
 *
 * ঘরগুলো: {slot} {pon} {onu} {sn} {mac} {name} {vlan} {profile}
 */
final class OnuCommands
{
    public const ACTIONS = ['authorize', 'deregister', 'vlan'];

    /** কোন ঘর কোন কাজে লাগে (ফর্মে যা চাইতে হবে) */
    public const NEEDS = [
        'authorize' => ['slot', 'pon', 'onu', 'sn', 'mac', 'name', 'profile'],
        'deregister' => ['slot', 'pon', 'onu', 'mac'],
        'vlan' => ['slot', 'pon', 'onu', 'vlan'],
    ];

    /** @return array<string, array<string, array<int, string>>> */
    public static function all(): array
    {
        $cdata = [
            'authorize' => ['enable', 'config', 'interface {pon_if} 0/{pon}', 'onu add {onu} sn {sn}', 'onu {onu} description {name}', 'exit', 'exit'],
            'deregister' => ['enable', 'config', 'interface {pon_if} 0/{pon}', 'no onu {onu}', 'exit', 'exit'],
            'vlan' => ['enable', 'config', 'interface {pon_if} 0/{pon}', 'onu {onu} service 1 gemport 1 vlan {vlan}', 'exit', 'exit'],
        ];
        $bdcom = [
            'authorize' => ['enable', 'config', 'interface epon0/{pon}', 'epon bind-onu mac {mac} {onu}', 'exit', 'exit'],
            'deregister' => ['enable', 'config', 'interface epon0/{pon}', 'no epon bind-onu mac {mac}', 'exit', 'exit'],
            'vlan' => ['enable', 'config', 'interface epon0/{pon}:{onu}', 'switchport pvid {vlan}', 'exit', 'exit'],
        ];
        $huawei = [
            'authorize' => ['enable', 'config', 'interface gpon 0/{slot}', 'ont add {pon} {onu} sn-auth {sn} omci ont-lineprofile-name {profile} ont-srvprofile-name {profile} desc {name}', 'quit', 'quit'],
            'deregister' => ['enable', 'config', 'interface gpon 0/{slot}', 'ont delete {pon} {onu}', 'quit', 'quit'],
            'vlan' => ['enable', 'config', 'service-port vlan {vlan} gpon 0/{slot}/{pon} ont {onu} gemport 1 multi-service user-vlan {vlan}', 'quit'],
        ];

        return [
            'vsol_epon' => $cdata,
            'vsol_gpon' => $cdata,
            'cdata_epon' => $cdata,
            'cdata_gpon' => $cdata,
            'bdcom_epon' => $bdcom,
            'bdcom_gpon' => [
                'authorize' => ['enable', 'config', 'interface gpon0/{pon}', 'gpon bind-onu sn {sn} {onu}', 'exit', 'exit'],
                'deregister' => ['enable', 'config', 'interface gpon0/{pon}', 'no gpon bind-onu {onu}', 'exit', 'exit'],
                'vlan' => ['enable', 'config', 'interface gpon0/{pon}:{onu}', 'switchport pvid {vlan}', 'exit', 'exit'],
            ],
            'huawei_gpon' => $huawei,
            'huawei_epon' => $huawei,
            'zte_gpon' => [
                'authorize' => ['configure terminal', 'interface gpon-olt_1/{slot}/{pon}', 'onu {onu} type {profile} sn {sn}', 'exit', 'exit'],
                'deregister' => ['configure terminal', 'interface gpon-olt_1/{slot}/{pon}', 'no onu {onu}', 'exit', 'exit'],
                'vlan' => ['configure terminal', 'interface gpon-onu_1/{slot}/{pon}:{onu}', 'switchport mode hybrid vport 1', 'service-port 1 user-vlan {vlan} vlan {vlan}', 'exit', 'exit'],
            ],
            'custom' => ['authorize' => [], 'deregister' => [], 'vlan' => []],
        ];
    }

    /** এই OLT এর কমান্ড: নিজের বসানো থাকলে সেগুলো, নাহলে ব্র্যান্ডের */
    public static function resolve(?string $profile, ?array $custom, string $action): array
    {
        $own = $custom[$action] ?? null;
        if (is_array($own) && $own !== []) {
            return array_values(array_filter(array_map(fn ($l) => trim((string) $l), $own), fn ($l) => $l !== ''));
        }

        return self::all()[$profile][$action] ?? [];
    }

    /**
     * ঘরগুলো বসিয়ে পাঠানোর মতো কমান্ড। যে ঘরের মান নেই তা খালি হয়ে যায়, তাই
     * ফাঁকা থাকলে আগে যাচাই করে নিতে হয় (OnuCli::check)।
     *
     * @param  array<string, string|int|null>  $values
     * @return array<int, string>
     */
    public static function render(array $lines, array $values, bool $gpon): array
    {
        $values['pon_if'] = $gpon ? 'gpon' : 'epon';
        $keys = array_map(fn ($k) => '{'.$k.'}', array_keys($values));

        return array_map(fn ($line) => trim(str_replace($keys, array_map(fn ($v) => self::safe($v), array_values($values)), $line)), $lines);
    }

    /** কমান্ডে নতুন লাইন বা সেমিকোলন ঢোকানো যাবে না (একটা ঘরে অন্য কমান্ড লিখে পাঠানো ঠেকাতে) */
    public static function safe(string|int|null $value): string
    {
        return mb_substr(preg_replace('/[^A-Za-z0-9 ._:\/-]/', '', (string) $value) ?? '', 0, 64);
    }
}
