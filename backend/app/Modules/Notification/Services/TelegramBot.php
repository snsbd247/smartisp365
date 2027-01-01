<?php

namespace App\Modules\Notification\Services;

use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\Setting;
use App\Modules\Customer\Models\Customer;
use App\Modules\Monitoring\Models\ServerMetric;
use App\Modules\Network\Services\LiveSpeed;
use App\Modules\Notification\Models\Alert;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;
use App\Modules\Olt\Support\OltSettings;
use Illuminate\Support\Str;

/**
 * Telegram এ লেখা কমান্ডের উত্তর (webhook)। শুধু দেখার কমান্ড — টাকা বা গ্রাহকের তথ্য বদলায় না।
 * গোপন টোকেন: notification.telegram_webhook_secret (encrypted); অনুমোদিত chat: telegram_chat_id + telegram_extra_chats।
 */
class TelegramBot
{
    public const SECRET = 'telegram_webhook_secret';

    public const EXTRA = 'telegram_extra_chats';

    public function __construct(private Telegram $telegram) {}

    public static function secret(): ?string
    {
        return Setting::get(Telegram::GROUP, self::SECRET) ?: null;
    }

    public static function url(string $secret): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1/telegram/'.$secret;
    }

    /** webhook বসায়: নতুন গোপন টোকেন বানিয়ে Telegram কে জানায় */
    public function enable(): ?string
    {
        $secret = Str::random(48);
        if ($this->telegram->api('setWebhook', [
            'url' => self::url($secret),
            'secret_token' => $secret,
            'allowed_updates' => ['message'],
            'drop_pending_updates' => true,
        ]) === null) {
            return null;
        }
        Setting::withoutEvents(fn () => Setting::put(Telegram::GROUP, self::SECRET, $secret, encrypted: true));

        return $secret;
    }

    public function disable(): bool
    {
        $this->telegram->api('deleteWebhook', ['drop_pending_updates' => true]);
        Setting::withoutEvents(fn () => Setting::put(Telegram::GROUP, self::SECRET, ''));

        return true;
    }

    /** @return string[] উত্তর পাবে যে chat গুলো */
    public static function allowed(): array
    {
        $extra = preg_split('/[\s,]+/', (string) Setting::get(Telegram::GROUP, self::EXTRA), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter(array_merge([(string) Setting::get(Telegram::GROUP, 'telegram_chat_id')], $extra)));
    }

    /** Telegram এর update — অচেনা chat বা কমান্ড ছাড়া বার্তায় কোনো উত্তর যায় না */
    public function handle(array $update): void
    {
        $message = $update['message'] ?? $update['edited_message'] ?? [];
        $chatId = (string) ($message['chat']['id'] ?? '');
        $text = trim((string) ($message['text'] ?? ''));
        if ($chatId === '' || ! str_starts_with($text, '/') || ! in_array($chatId, self::allowed(), true)) {
            return;
        }
        [$command, $argument] = array_pad(preg_split('/\s+/', $text, 2), 2, '');
        $this->telegram->reply($chatId, $this->answer(strtolower(strtok(ltrim($command, '/'), '@') ?: ''), trim($argument)));
    }

    public function answer(string $command, string $argument = ''): string
    {
        return match ($command) {
            'status' => $this->status(),
            'alerts' => $this->alerts(),
            'customer' => $this->customer($argument),
            'onu' => $this->onu($argument),
            'collection' => $this->collection(),
            default => $this->help(),
        };
    }

    private function help(): string
    {
        return "যা জানতে পারেন:\n/status — সার্ভার, ডিভাইস ও ONU এর অবস্থা\n/alerts — এখন খোলা অ্যালার্ট\n/customer কোড বা মোবাইল — গ্রাহকের তথ্য\n/onu সিরিয়াল — ONU এর অবস্থা\n/collection — আজ ও এই মাসের কালেকশন";
    }

    private function status(): string
    {
        $metric = ServerMetric::latest('checked_at')->first();
        $devices = NetworkDevice::where('is_active', true)->selectRaw("COUNT(*) total, SUM(status = 'online') online, SUM(onu_total) onus, SUM(onu_online) onu_online")->first();
        $alerts = Alert::active()->selectRaw("COUNT(*) total, SUM(severity = 'critical') critical")->first();

        return implode("\n", [
            '🖥 সার্ভার: CPU '.($metric->cpu_percent ?? '-').'% · RAM '.($metric->memory_percent ?? '-').'%'.($metric ? ' ('.$metric->checked_at->format('H:i').')' : ''),
            '🌐 ডিভাইস চালু: '.(int) $devices?->online.' / '.(int) $devices?->total,
            '🔌 ONU চালু: '.(int) $devices?->onu_online.' / '.(int) $devices?->onus,
            '🔔 খোলা অ্যালার্ট: '.(int) $alerts?->total.' (গুরুতর '.(int) $alerts?->critical.')',
        ]);
    }

    private function alerts(): string
    {
        $alerts = Alert::active()->orderByDesc('opened_at')->limit(10)->get();
        if ($alerts->isEmpty()) {
            return '✅ এখন কোনো খোলা অ্যালার্ট নেই।';
        }

        return $alerts->map(fn (Alert $alert) => ($alert->severity === Alert::CRITICAL ? '🔴 ' : '⚠️ ').$alert->message
            .' ('.$alert->opened_at->diffForHumans(short: true).')')->implode("\n");
    }

    private function customer(string $query): string
    {
        if ($query === '') {
            return 'গ্রাহকের কোড বা মোবাইল নম্বর লিখুন, যেমন: /customer 000002';
        }
        $customer = Customer::with(['services.package', 'zone', 'area'])
            ->where('code', $query)->orWhere('mobile', 'like', '%'.$query)->first();
        if (! $customer) {
            return 'এই কোড বা মোবাইলে কোনো গ্রাহক পাওয়া যায়নি: '.$query;
        }
        $service = $customer->services->first();
        $package = $service?->package;
        $live = $service ? app(LiveSpeed::class)->for($service) : null;
        $onu = $service ? Onu::forService($service->id)->first() : null;

        return implode("\n", array_filter([
            '👤 '.$customer->name.' ('.$customer->code.')',
            '📱 '.$customer->mobile.($customer->area ? ' · '.$customer->area->name : ''),
            '📦 '.($package?->name ?? 'প্যাকেজ নেই')
                .($package?->download_kbps ? ' · '.self::mbps($package->download_kbps * 1000).'/'.self::mbps($package->upload_kbps * 1000).' Mbps' : '')
                .' · অবস্থা: '.(self::STATUS[$customer->status] ?? $customer->status),
            $live ? '📡 এখন: ডাউন '.self::mbps($live['down']).' · আপ '.self::mbps($live['up']).' Mbps' : null,
            $onu ? '🔌 ONU '.$onu->serial.' · অবস্থা: '.$onu->status
                .($onu->rx_power ? ' · সিগন্যাল '.$onu->rx_power.' dBm ('.OltSettings::levelLabel((float) $onu->rx_power).')' : '') : null,
            '💰 বকেয়া: ৳'.CustomerNotifier::money($customer->balance),
            $service?->expiry_at ? '📅 মেয়াদ: '.$service->expiry_at->format('d-m-Y') : null,
        ]));
    }

    /** bps কে পড়ার মতো Mbps এ */
    private static function mbps(int $bps): string
    {
        return rtrim(rtrim(number_format($bps / 1000000, 2, '.', ''), '0'), '.') ?: '0';
    }

    private function onu(string $serial): string
    {
        if ($serial === '') {
            return 'ONU এর সিরিয়াল লিখুন, যেমন: /onu HWTC12345678';
        }
        $onu = Onu::with(['device', 'service.customer'])->present()
            ->where('serial', Onu::canonical($serial) ?? $serial)->orWhere('mac', 'like', '%'.$serial.'%')->first();
        if (! $onu) {
            return 'এই সিরিয়ালে কোনো ONU পাওয়া যায়নি: '.$serial;
        }
        $customer = $onu->service?->customer;

        return implode("\n", array_filter([
            '🔌 '.$onu->serial.' · '.$onu->device?->name,
            '📶 অবস্থা: '.$onu->status.($onu->rx_power ? ' · সিগন্যাল '.$onu->rx_power.' dBm' : ''),
            $onu->port ? '🔗 পোর্ট: '.$onu->port : null,
            $customer ? '👤 '.$customer->name.' ('.$customer->code.')' : null,
            $onu->last_online_at ? '🕒 শেষ চালু: '.$onu->last_online_at->format('d-m-Y H:i') : null,
        ]));
    }

    private function collection(): string
    {
        $today = Payment::where('status', 'verified')->where('paid_at', '>=', today());
        $month = Payment::where('status', 'verified')->where('paid_at', '>=', now()->startOfMonth());

        return implode("\n", [
            '💰 আজ: ৳'.CustomerNotifier::money((clone $today)->sum('amount')).' ('.(clone $today)->count().'টি)',
            '📅 এই মাসে: ৳'.CustomerNotifier::money($month->sum('amount')),
            '🔴 মোট বকেয়া: ৳'.CustomerNotifier::money(Customer::where('balance', '>', 0)->sum('balance')),
        ]);
    }

    private const STATUS = ['active' => 'চালু', 'suspended' => 'বন্ধ', 'pending' => 'অপেক্ষমাণ', 'left' => 'ছেড়ে গেছে', 'hotspot' => 'হটস্পট'];
}
