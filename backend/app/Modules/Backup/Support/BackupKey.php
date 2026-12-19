<?php

namespace App\Modules\Backup\Support;

use App\Modules\Core\Models\Setting;
use RuntimeException;

/**
 * ব্যাকআপের encryption key। settings এ এনক্রিপ্টেড থাকে, আর মালিক একটা কপি পিসির বাইরে রাখেন —
 * পিসি নষ্ট হলে ওই কপি ছাড়া ব্যাকআপ খোলা যাবে না। একবার তৈরি হলে আর বদলায় না, যাতে সব ব্যাকআপ একই key তে খোলে।
 */
class BackupKey
{
    /** কাগজে লিখতে গুলিয়ে যায় বলে I, O, 0, 1 নেই */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function get(): ?string
    {
        return Setting::get('backup', 'encryption_key');
    }

    public static function create(): string
    {
        if (self::get() !== null) {
            throw new RuntimeException('Encryption key আগেই তৈরি করা আছে');
        }
        $key = '';
        for ($i = 0; $i < 40; $i++) { // ২০০ বিট
            $key .= ($i && $i % 8 === 0 ? '-' : '').self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        Setting::withoutEvents(fn () => Setting::put('backup', 'encryption_key', $key, encrypted: true));

        return $key;
    }

    /** key চেনার জন্য, key নিজে নয় */
    public static function fingerprint(string $key): string
    {
        return substr(hash('sha256', 'smartisp-backup|'.$key), 0, 12);
    }
}
