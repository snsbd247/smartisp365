<?php

namespace App\Modules\Btrc\Support;

use App\Modules\Core\Models\Setting;

/** Studio → BTRC লগ → লগ সোর্স → সেটিংস (settings group `btrc`) */
final class BtrcSettings
{
    public const GROUP = 'btrc';

    public const DEFAULTS = [
        'collector' => false,        // এই সার্ভারে লগ নেওয়া হবে কি না
        'syslog_port' => 5140,       // ৫১৪ পোর্টে Linux এ বাড়তি অনুমতি লাগে, তাই এটা
        'flow_port' => 2055,
        'server_address' => null,    // ডিভাইস থেকে এই সার্ভারের IP; খালি হলে নেটওয়ার্ক সেটিংসেরটা
        'store' => 'database',       // database = MySQL (ছোট নেটওয়ার্ক), clickhouse = বড় নেটওয়ার্ক
        'clickhouse_url' => 'http://127.0.0.1:8123',
        'clickhouse_database' => 'smartisp_logs',
        'clickhouse_user' => 'default',
        'hot_days' => 90,            // এত দিন ডাটাবেসে; এর পর শুধু আর্কাইভ ফাইলে
        'archive_days' => 365,       // আর্কাইভ ফাইল এত দিন
        'archive_path' => null,      // খালি = storage/app/btrc
        'copy_path' => null,         // বাইরের হার্ডডিস্ক বা NAS
        'stale_minutes' => 10,       // NAT লগ এত মিনিট না এলে অ্যালার্ট
        'unlock_minutes' => 15,      // 2FA কোড দেওয়ার পর কতক্ষণ খোঁজা যাবে
        'started_on' => null,        // যেদিন থেকে লগ নেওয়া শুরু
    ];

    public static function all(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(Setting::group(self::GROUP), self::DEFAULTS));
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    public static function clickhousePassword(): string
    {
        return (string) Setting::get(self::GROUP, 'clickhouse_password', '');
    }

    public static function archivePath(): string
    {
        return rtrim(self::get('archive_path') ?: storage_path('app/btrc'), '/\\');
    }
}
