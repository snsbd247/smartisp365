<?php

namespace App\Modules\Notification\Services;

use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\Setting;
use App\Modules\Customer\Models\Customer;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Support\Models\Ticket;

/** মালিকের জন্য প্রতিদিনের সারাংশ Telegram ও ইমেইলে (settings group `notification`) */
class DailySummary
{
    public const DEFAULTS = [
        'daily_summary' => true,          // চালু/বন্ধ
        'daily_summary_time' => '21:00',  // কখন পাঠাবে
    ];

    public function __construct(private Telegram $telegram, private OfficeMail $mail) {}

    public static function settings(): array
    {
        return array_replace(self::DEFAULTS, array_intersect_key(Setting::group(Telegram::GROUP), self::DEFAULTS));
    }

    /** সময় হলে আজ একবার পাঠায় */
    public function due(): bool
    {
        $settings = self::settings();

        return $settings['daily_summary'] && ($this->telegram->configured() || $this->mail->configured())
            && now()->format('H:i') >= $settings['daily_summary_time']
            && Setting::get(Telegram::GROUP, 'daily_summary_sent') !== today()->toDateString();
    }

    public function send(): bool
    {
        $text = $this->text();
        if (! array_filter([$this->telegram->send($text), $this->mail->toOffice('আজকের সারাংশ '.today()->format('d-m-Y'), $text)])) {
            return false;
        }
        Setting::withoutEvents(fn () => Setting::put(Telegram::GROUP, 'daily_summary_sent', today()->toDateString()));

        return true;
    }

    public function text(): string
    {
        $today = today();
        $payments = Payment::where('status', 'verified')->where('paid_at', '>=', $today);
        $methods = (clone $payments)->selectRaw('method, SUM(amount) total')->groupBy('method')->get()
            ->map(fn ($row) => (self::METHODS[$row->method] ?? $row->method).' ৳'.CustomerNotifier::money($row->total))->implode(', ');
        $month = Payment::where('status', 'verified')->where('paid_at', '>=', now()->startOfMonth())->sum('amount');
        $sms = NotificationLog::where('created_at', '>=', $today)->whereIn('status', ['sent', 'delivered', 'test'])->sum('parts');

        $lines = [
            '📊 আজকের সারাংশ — '.$today->format('d-m-Y'),
            '',
            '💰 আজ কালেকশন: ৳'.CustomerNotifier::money((clone $payments)->sum('amount')).' ('.(clone $payments)->count().'টি)'.($methods ? "\n   {$methods}" : ''),
            '📅 এই মাসে: ৳'.CustomerNotifier::money($month),
            '👤 নতুন কাস্টমার: '.Customer::where('created_at', '>=', $today)->where('status', '!=', 'hotspot')->count().' · ছেড়ে গেছে: '.Customer::where('left_at', '>=', $today->toDateString())->count(),
            '🔴 বকেয়া: ৳'.CustomerNotifier::money(Customer::where('balance', '>', 0)->sum('balance')).' ('.Customer::where('balance', '>', 0)->count().' জন)'
                .' · বন্ধ: '.Customer::where('status', 'suspended')->count().' জন',
            '🎫 খোলা টিকেট: '.Ticket::whereIn('status', Ticket::ACTIVE)->count().' (সময় পার '.Ticket::whereIn('status', Ticket::ACTIVE)->whereNotNull('sla_breached_at')->count().')'
                .' · আজ সমাধান: '.Ticket::where('resolved_at', '>=', $today)->count(),
            '✉️ আজ SMS: '.(int) $sms,
        ];

        return implode("\n", $lines);
    }

    private const METHODS = ['cash' => 'ক্যাশ', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ', 'rocket' => 'রকেট', 'bank' => 'ব্যাংক',
        'reseller_balance' => 'রিসেলার', 'deposit' => 'জামানত সমন্বয়', 'sslcommerz' => 'কার্ড', 'upay' => 'উপায়', 'test' => 'টেস্ট', 'online' => 'অনলাইন', 'other' => 'অন্যান্য'];
}
