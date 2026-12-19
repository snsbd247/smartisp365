<?php

namespace App\Modules\Monitoring\Support;

use App\Modules\Notification\Services\Telegram;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use PDOException;
use Throwable;

/**
 * ডাটাবেস বন্ধ হলে cache, সেটিংস, অ্যালার্ট টেবিল কিছুই পড়া যায় না, আর schedule:run প্রতি মিনিটে এরর দেয়।
 * সেই এরর (bootstrap/app.php) থেকেই এখানে ধরা হয়; অবস্থা ফাইলে, বার্তা সরাসরি Telegram এ।
 * ডাটাবেস ফিরলে health:check এটাকে অ্যালার্ট হিসেবে লিখে রাখে।
 */
class DatabaseWatch
{
    /** এর কম সময় হলে (যেমন MySQL রিস্টার্ট) জানানোর দরকার নেই */
    private const MIN_SECONDS = 50;

    public function inspect(Throwable $e): void
    {
        // ওয়েব রিকোয়েস্ট বার্তা পাঠাতে গিয়ে আটকাবে না; scheduler প্রতি মিনিটে এমনিতেই এখানে আসে
        if (! app()->runningInConsole() || ! $this->isConnectionError($e)) {
            return;
        }
        try {
            $state = $this->state() ?? ['since' => now()->timestamp, 'notified' => false];
            $state['last'] = now()->timestamp;
            if (! $state['notified'] && $state['last'] - $state['since'] >= self::MIN_SECONDS) {
                $from = Carbon::createFromTimestamp($state['since'], config('app.timezone'))->format('h:i A');
                $state['notified'] = app(Telegram::class)->send("🔴 ডাটাবেস (MySQL) চলছে না, {$from} থেকে। অ্যাপ ও ব্যাকআপ বন্ধ আছে।");
            }
            File::put($this->file(), json_encode($state), true);
        } catch (Throwable) {
            // মূল এররটাই গুরুত্বপূর্ণ
        }
    }

    /** ডাটাবেস চালু থাকলে: সদ্য শেষ হওয়া সমস্যাটা একবার ফেরত দেয় @return ?array{since: Carbon, notified: bool} */
    public function takeOutage(): ?array
    {
        $state = $this->state();
        if (! $state) {
            return null;
        }
        File::delete($this->file());

        return $state['last'] - $state['since'] < self::MIN_SECONDS ? null : [
            'since' => Carbon::createFromTimestamp($state['since'], config('app.timezone')),
            'notified' => $state['notified'],
        ];
    }

    private function isConnectionError(Throwable $e): bool
    {
        // 2002/2003 চলছে না, 2006 সংযোগ কেটে গেছে, 1040 জায়গা নেই, 1045/1049 পাসওয়ার্ড বা ডাটাবেস নেই
        return $e instanceof PDOException && preg_match('/SQLSTATE\[\w+\](:[^\[]*)? ?\[?(2002|2003|2006|1040|1045|1049)\b/', $e->getMessage());
    }

    private function state(): ?array
    {
        return is_file($this->file()) ? json_decode(File::get($this->file()), true) : null;
    }

    private function file(): string
    {
        return storage_path('framework/database-down.json');
    }
}
