<?php

namespace App\Modules\Olt\Support;

/**
 * কোন ব্র্যান্ডের OLT এ ONU এর তথ্য SNMP র কোথায় (architecture.md §৭ ড)।
 * OID নির্মাতার MIB থেকে নেওয়া; আসল OLT তে যাচাই হয়নি, তাই প্রতিটা ঘর OLT অনুযায়ী বদলানো যায়।
 *
 * index = সারির নম্বর থেকে পোর্ট ও ONU:
 *   if_onu  = ifIndex.onu            if     = ONU নিজেই একটা interface (EPON0/1:5)
 *   pon_onu = pon.onu                packed = device/card/pon/onu এক সংখ্যায় (৮ বিট করে)
 * fields: oid (কমা দিয়ে বিকল্প), mul ও add (মান × mul + add), map (status ও cause এর অনুবাদ)
 */
final class OnuProfiles
{
    public const FIELDS = ['serial', 'mac', 'name', 'model', 'status', 'cause', 'rx', 'olt_rx', 'tx', 'temperature', 'distance'];

    public const INDEXES = ['if_onu', 'if', 'pon_onu', 'packed'];

    public const STATUSES = ['online', 'offline', 'los', 'dying_gasp'];

    private const HUAWEI_DOWN = ['1' => 'los', '2' => 'los', '3' => 'los', '4' => 'los', '13' => 'dying_gasp'];

    /** G.984 এর অবস্থা, ZTE ও VSOL একই ক্রমে দেয় */
    private const PHASE = ['0' => 'offline', '1' => 'los', '2' => 'online', '3' => 'online', '4' => 'dying_gasp', '5' => 'offline', '6' => 'offline'];

    private const BDCOM_STATUS = ['0' => 'online', '1' => 'online', '2' => 'offline', '3' => 'online', '4' => 'los', '5' => 'offline'];

    public static function all(): array
    {
        $hw = '1.3.6.1.4.1.2011.6.128.1.1.2';
        $zte = '1.3.6.1.4.1.3902.1012.3';
        $bd = '1.3.6.1.4.1.3320';
        $vs = '1.3.6.1.4.1.37950.1.1';
        $cd = '1.3.6.1.4.1.17409.2';

        return [
            'vsol_epon' => ['label' => 'VSOL EPON (V1600D)', 'index' => 'pon_onu', 'fields' => [
                'mac' => ['oid' => "{$vs}.5.12.1.25.1.5"],
                'name' => ['oid' => "{$vs}.5.12.1.25.1.9"],
                'model' => ['oid' => "{$vs}.5.12.1.25.1.13, {$vs}.5.12.1.25.1.6"],
                'status' => ['oid' => "{$vs}.5.12.1.25.1.4", 'map' => ['0' => 'offline', '1' => 'online']],
                'cause' => ['oid' => "{$vs}.5.12.1.25.1.15", 'map' => ['0' => 'los', '1' => 'dying_gasp']],
                'rx' => ['oid' => "{$vs}.5.12.2.1.8.1.7, {$vs}.5.12.2.1.13.1.7"],
                'tx' => ['oid' => "{$vs}.5.12.2.1.8.1.6, {$vs}.5.12.2.1.13.1.6"],
                'temperature' => ['oid' => "{$vs}.5.12.2.1.8.1.3, {$vs}.5.12.2.1.13.1.3"],
                'distance' => ['oid' => "{$vs}.5.12.1.25.1.17"],
            ]],
            'vsol_gpon' => ['label' => 'VSOL GPON (V1600G)', 'index' => 'pon_onu', 'fields' => [
                'serial' => ['oid' => "{$vs}.6.1.1.4.1.5, {$vs}.6.1.1.2.1.5"],
                'name' => ['oid' => "{$vs}.6.1.1.4.1.24"],
                'model' => ['oid' => "{$vs}.6.1.1.2.1.6, {$vs}.6.1.1.4.1.17"],
                'status' => ['oid' => "{$vs}.6.1.1.1.1.5", 'map' => self::PHASE],
                'rx' => ['oid' => "{$vs}.6.1.1.3.1.7"],
                'tx' => ['oid' => "{$vs}.6.1.1.3.1.6"],
                'temperature' => ['oid' => "{$vs}.6.1.1.3.1.3"],
                'distance' => ['oid' => "{$vs}.6.1.1.12.1.3"],
            ]],
            'bdcom_epon' => ['label' => 'BDCOM EPON (P3310 / P3608)', 'index' => 'if', 'fields' => [
                'mac' => ['oid' => "{$bd}.101.10.1.1.3"],
                'model' => ['oid' => "{$bd}.101.10.1.1.2"],
                'status' => ['oid' => "{$bd}.101.10.1.1.26", 'map' => self::BDCOM_STATUS],
                'rx' => ['oid' => "{$bd}.101.10.5.1.5", 'mul' => 0.1],
                'tx' => ['oid' => "{$bd}.101.10.5.1.6", 'mul' => 0.1],
                'temperature' => ['oid' => "{$bd}.101.10.5.1.2", 'mul' => 0.00390625], // ১/২৫৬ ডিগ্রি
                'distance' => ['oid' => "{$bd}.101.10.1.1.27"],
            ]],
            'bdcom_gpon' => ['label' => 'BDCOM GPON (GP3600)', 'index' => 'if', 'fields' => [
                'serial' => ['oid' => "{$bd}.10.3.1.1.4"],
                'model' => ['oid' => "{$bd}.10.3.1.1.9"],
                'status' => ['oid' => "{$bd}.10.3.3.1.4", 'map' => self::BDCOM_STATUS],
                'rx' => ['oid' => "{$bd}.10.3.4.1.2", 'mul' => 0.1],
                'tx' => ['oid' => "{$bd}.10.3.4.1.3", 'mul' => 0.1],
                'distance' => ['oid' => "{$bd}.10.3.1.1.33"],
            ]],
            'cdata_epon' => ['label' => 'C-Data EPON (FD11xx / FD12xx)', 'index' => 'packed', 'fields' => [
                'mac' => ['oid' => "{$cd}.3.4.1.1.7"],
                'name' => ['oid' => "{$cd}.3.4.1.1.2"],
                'status' => ['oid' => "{$cd}.3.4.1.1.8", 'map' => ['1' => 'online', '2' => 'offline']],
                'rx' => ['oid' => "{$cd}.3.4.2.1.4", 'mul' => 0.01],
                'tx' => ['oid' => "{$cd}.3.4.2.1.5", 'mul' => 0.01],
                'temperature' => ['oid' => "{$cd}.3.4.2.1.8", 'mul' => 0.01],
                'distance' => ['oid' => "{$cd}.3.4.1.1.15"],
            ], 'reboot' => ['oid' => "{$cd}.3.4.1.1.17", 'value' => 1]],
            'cdata_gpon' => ['label' => 'C-Data GPON (FD15xx / FD16xx)', 'index' => 'packed', 'fields' => [
                'serial' => ['oid' => "{$cd}.8.4.1.1.3"],
                'name' => ['oid' => "{$cd}.8.4.1.1.2"],
                'model' => ['oid' => "{$cd}.8.4.1.1.6"],
                'status' => ['oid' => "{$cd}.8.4.1.1.7", 'map' => ['1' => 'online', '2' => 'offline']],
                'rx' => ['oid' => "{$cd}.8.4.4.1.4", 'mul' => 0.01],
                'tx' => ['oid' => "{$cd}.8.4.4.1.5", 'mul' => 0.01],
                'temperature' => ['oid' => "{$cd}.8.4.4.1.8", 'mul' => 0.01],
                'distance' => ['oid' => "{$cd}.8.4.1.1.9"],
            ], 'reboot' => ['oid' => "{$cd}.8.4.1.1.10", 'value' => 1]],
            'huawei_gpon' => ['label' => 'Huawei GPON (MA5600 / MA5800)', 'index' => 'if_onu', 'fields' => [
                'serial' => ['oid' => "{$hw}.43.1.3"],
                'name' => ['oid' => "{$hw}.43.1.9"],
                'status' => ['oid' => "{$hw}.46.1.15", 'map' => ['1' => 'online', '2' => 'offline']],
                'cause' => ['oid' => "{$hw}.46.1.24", 'map' => self::HUAWEI_DOWN],
                'rx' => ['oid' => "{$hw}.51.1.4", 'mul' => 0.01],
                'olt_rx' => ['oid' => "{$hw}.51.1.6", 'mul' => 0.01, 'add' => -100],
                'tx' => ['oid' => "{$hw}.51.1.3", 'mul' => 0.01],
                'temperature' => ['oid' => "{$hw}.51.1.1"],
                'distance' => ['oid' => "{$hw}.46.1.20"],
            ], 'reboot' => ['oid' => "{$hw}.46.1.2", 'value' => 1]],
            'huawei_epon' => ['label' => 'Huawei EPON (MA5600 / MA5800)', 'index' => 'if_onu', 'fields' => [
                'mac' => ['oid' => "{$hw}.53.1.3"],
                'name' => ['oid' => "{$hw}.53.1.9"],
                'status' => ['oid' => "{$hw}.57.1.15", 'map' => ['1' => 'online', '2' => 'offline']],
                'cause' => ['oid' => "{$hw}.57.1.25", 'map' => self::HUAWEI_DOWN],
                'rx' => ['oid' => "{$hw}.104.1.5", 'mul' => 0.01],
                'tx' => ['oid' => "{$hw}.104.1.4", 'mul' => 0.01],
                'temperature' => ['oid' => "{$hw}.104.1.2"],
                'distance' => ['oid' => "{$hw}.57.1.19"],
            ]],
            'zte_gpon' => ['label' => 'ZTE GPON (C300 / C320)', 'index' => 'if_onu', 'fields' => [
                'serial' => ['oid' => "{$zte}.28.1.1.5"],
                'name' => ['oid' => "{$zte}.28.1.1.2, {$zte}.28.1.1.3"],
                'model' => ['oid' => "{$zte}.50.11.2.1.17, {$zte}.28.1.1.1"],
                'status' => ['oid' => "{$zte}.28.2.1.4", 'map' => self::PHASE],
                'rx' => ['oid' => "{$zte}.50.12.1.1.10", 'mul' => 0.002, 'add' => -30],
                'tx' => ['oid' => "{$zte}.50.12.1.1.14", 'mul' => 0.002, 'add' => -30],
                'distance' => ['oid' => "{$zte}.11.4.1.2"],
            ]],
            // অন্য ব্র্যান্ড: ঘরগুলো নিজে বসাতে হবে
            'custom' => ['label' => 'অন্য ব্র্যান্ড (নিজে বসাবেন)', 'index' => 'if_onu', 'fields' => ['status' => ['oid' => '', 'map' => ['1' => 'online', '2' => 'offline']]]],
        ];
    }

    /** ডিভাইসে বদলানো ঘর থাকলে সেগুলোই, নাহলে ব্র্যান্ডের */
    public static function resolve(?string $key, ?array $custom): ?array
    {
        $base = self::all()[$key] ?? null;

        return $base && $custom ? ['label' => $base['label']] + $custom : $base;
    }
}
