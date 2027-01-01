<?php

namespace App\Modules\Demo\Services\Parts;

use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Billing\Models\Coupon;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Billing\Services\CouponService;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Services\ApprovalService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerDocument;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Models\Referral;
use App\Modules\Customer\Services\CustomerRegistrar;
use App\Modules\Customer\Services\ReferralService;
use App\Modules\Customer\Services\ResellerService;
use App\Modules\Customer\Support\ReferralSettings;
use App\Modules\Demo\Services\DemoWorld;
use App\Modules\Inventory\Models\InventorySerial;
use App\Modules\Inventory\Services\DeviceService;
use App\Modules\Package\Support\UpsellSettings;
use App\Modules\Payment\Models\GatewayTransaction;
use App\Modules\Payment\Models\MfsDevice;
use App\Modules\Payment\Services\Gateways\GatewayResult;
use App\Modules\Payment\Services\MfsInbox;
use App\Modules\Payment\Services\OnlinePaymentService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** ৬৪ জন কাস্টমার (১৬ জন রিসেলারের), মাসিক বিল, নানা মাধ্যমে পেমেন্ট, বকেয়ায় বন্ধ, মওকুফ, ছেড়ে যাওয়া */
final class Customers
{
    public const COUNT = 64;

    private const FIRST = ['আব্দুল', 'মোহাম্মদ', 'রফিকুল', 'সাইফুল', 'জাহাঙ্গীর', 'আনোয়ার', 'মনিরুল', 'হাবিবুর', 'শফিকুল', 'ইমরান', 'তারেক', 'আরিফ', 'সুমন', 'রাকিব', 'নুসরাত', 'ফাতেমা', 'সাবিনা', 'রোকেয়া', 'সালমা', 'মাহমুদা', 'লিপি', 'শিউলি'];

    private const LAST = ['রহমান', 'ইসলাম', 'হোসেন', 'আহমেদ', 'করিম', 'মিয়া', 'চৌধুরী', 'সরকার', 'খান', 'মোল্লা', 'শেখ', 'তালুকদার', 'বেগম'];

    /** কাস্টমার id => কে কেমন টাকা দেয় @var array<int, string> */
    private array $habit = [];

    private ?MfsDevice $phone = null;

    public function __construct(private DemoWorld $w, private CustomerRegistrar $registrar, private BillingService $billing, private ResellerService $resellers, private DeviceService $devices,
        private OnlinePaymentService $online, private MfsInbox $inbox, private ApprovalService $approvals, private VoucherService $vouchers, private Stock $stock) {}

    public function build(): void
    {
        $w = $this->w;
        $days = (int) $w->start->diffInDays($w->now);
        for ($i = 0; $i < self::COUNT; $i++) {
            // প্রথম ৩৬ জন আগে থেকেই ছিল (ইমপোর্ট করা কাস্টমারের মতো), বাকিরা পরে পরে এসেছে
            $old = $i < 36;
            $at = $old ? $w->start->copy()->setTime(10, 0)->addMinutes($i * 3) : $w->start->copy()->addDays(4 + (int) (($i - 36) * max(1, $days - 6) / (self::COUNT - 36)))->setTime(mt_rand(11, 16), mt_rand(0, 59));
            $w->on($at, fn () => $this->join($i, $old));
        }
        $w->on($w->start->copy()->setTime(9, 0), fn () => $this->phone = MfsDevice::create(['name' => 'অফিসের ফোন (ডেমো)', 'number' => $w->mobile(950), 'token_hash' => hash('sha256', Str::random(40)), 'token_hint' => 'demo',
            'is_active' => false, 'created_by' => $w->admin->id]));
        $w->daily('00:35', fn () => $this->billing->runDaily());
        $w->daily('10:00', fn () => Artisan::call('sms:reminders'));
        $w->daily('10:30', fn ($at) => $this->collect($at));
        $w->monthly(3, '11:20', fn () => $this->topUps());
        $w->on($w->start->copy()->addDays(40)->setTime(12, 0), fn () => $this->leave(5));
        $w->on($w->start->copy()->addDays(75)->setTime(12, 0), fn () => $this->leave(29));
        $w->on($w->now->copy()->subDays(24)->setTime(15, 0), fn () => $this->waiver('approved'));
        $w->on($w->now->copy()->subDays(11)->setTime(15, 0), fn () => $this->waiver('rejected'));
        $w->on($w->now->copy()->subDay()->setTime(15, 0), fn () => $this->waiver('pending'));
        $w->on($w->now->copy()->subDays(16)->setTime(16, 0), fn () => $this->wrongPayment());
        $w->on($w->now->copy()->subDays(3)->setTime(19, 0), fn () => $this->promise());
        $w->on($w->now->copy()->subDays(8)->setTime(17, 0), fn () => $this->refund());
        $w->on($w->now->copy()->subDays(20)->setTime(12, 0), fn () => $this->rewards());
        $w->on($w->now->copy()->subHours(5), fn () => $this->smsInbox());
    }

    private function join(int $i, bool $old): void
    {
        $w = $this->w;
        $branch = $i % 8 < 5 ? 0 : 1;
        $reseller = $i % 4 === 3 ? $w->things["reseller.{$branch}"] : null;
        $area = $w->things['area.'.($branch ? 7 + $i % 4 : $i % 7)];
        $center = $w->things["branch.{$branch}"];
        $free = $i === 8;
        $name = self::FIRST[$i % count(self::FIRST)].' '.self::LAST[($i * 5 + 3) % count(self::LAST)];
        $customer = $this->registrar->create([
            'branch_id' => $center->id, 'zone_id' => $area->zone_id, 'area_id' => $area->id, 'reseller_id' => $reseller?->id, 'name' => $name, 'father_name' => $i % 3 ? null : 'মৃত '.self::LAST[$i % 12].' আলী',
            'mobile' => $w->mobile($i + 1), 'email' => $i % 4 ? null : "customer{$i}@example.com", 'nid_number' => $i % 5 === 4 ? null : '99900000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'dob' => sprintf('%d-%02d-%02d', 1970 + $i % 30, 1 + $i % 12, 1 + $i % 27), 'address' => 'বাসা '.($i + 3).', '.$area->name.', '.explode(',', $center->address)[1],
            'lat' => round($center->lat + ($i * 37 % 40 - 20) / 3200, 6), 'lng' => round($center->lng + ($i * 53 % 40 - 20) / 3000, 6), 'connection_date' => $old ? today()->subDays(60 + $i * 9) : today(),
            'portal_password' => $w->password, 'portal_enabled' => true, 'status' => $free ? 'free' : 'pending', 'referrer' => $i % 9 === 0 ? 'মাইকিং' : null, 'notes' => null,
        ])->refresh();
        $w->things["customer.{$i}"] = $customer->id;
        $this->habit[$customer->id] = match (true) {
            $i % 13 === 7 => 'stops', $i % 9 === 4 => 'advance', $i % 4 === 2 => 'late', default => 'good',
        };

        $key = match (true) {
            $i % 16 === 9 => 'office60', $i % 16 === 14 => 'dhcp15', default => ['home10', 'home20', 'home20', 'home30', 'home20', 'home10', 'home50'][$i % 7],
        };
        $package = $w->things["package.{$key}"];
        $type = $package->connection_type;
        $service = [
            'package_id' => $package->id, 'connection_type' => $type, 'router_id' => $w->things["router.{$branch}"]->id, 'username' => $type === 'pppoe' ? 'demo'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT) : null,
            'password' => $type === 'pppoe' ? (string) mt_rand(100000, 999999) : null, 'mac_address' => $w->mac('B0:4E:26'), 'ip_address' => $type === 'pppoe' ? null : '10.'.(20 + $branch).'.'.($type === 'static' ? 5 : 6).'.'.(10 + $i),
            'discount' => $i % 11 === 3 ? 50 : 0, 'grace_days' => $i % 6 === 0 ? 2 : 0, 'billing_day' => $i % 3 === 0 ? 1 + $i % 5 : null,
        ];
        if ($old) {
            $this->billing->openService($customer, array_filter($service, fn ($v) => $v !== null), today(), 'none', 0, $free ? null : today()->addDays(2 + $i * 7 % 26));
            $ownership = $i % 7 === 1 ? ['ownership' => 'rent', 'monthly_rent' => 50, 'deposit' => 500] : ['ownership' => 'free'];
            $this->devices->record($customer, $w->things['product.onu'], ['customer_service_id' => $customer->services()->value('id'), 'serial' => 'HWTC'.strtoupper(sprintf('%08x', 0x5A000000 + $i * 4099)),
                'mac' => $w->mac('48:57:54'), 'installed_at' => $customer->connection_date] + $ownership);
        } else {
            $this->billing->openService($customer, array_filter($service, fn ($v) => $v !== null), today(), $i % 3 === 0 ? 'prorated' : 'full', 500);
            $this->stock->install($customer, $branch, $i % 5 === 0);
            $w->on(now()->addMinutes(40), fn () => $this->pay($customer->id, 'cash')); // নতুন লাইনে সাথে সাথেই টাকা
        }
        if ($i % 5 !== 4) {
            $this->kyc($customer, $i);
        }
    }

    private function kyc(Customer $customer, int $i): void
    {
        foreach (['nid_front' => 'DEMO NID FRONT', 'photo' => 'DEMO PHOTO'] as $type => $text) {
            $path = "kyc/{$customer->id}/".Str::uuid().'.bin';
            $file = $this->w->picture($text, [30, 64, 175], [14, 116, 144], 480, 300);
            Storage::disk('local')->put($path, Crypt::encryptString($file));
            CustomerDocument::create(['customer_id' => $customer->id, 'type' => $type, 'name' => "demo-{$type}.jpg", 'path' => $path, 'mime' => 'image/jpeg', 'size' => strlen($file), 'uploaded_by' => $this->w->admin->id]);
        }
        $customer->update(['kyc_status' => $i % 7 === 6 ? 'pending' : 'verified']);
    }

    // ── টাকা আসা ────────────────────────────────────────

    private function collect(Carbon $at): void
    {
        $stop = $this->w->now->copy()->subDays(50);
        $due = Invoice::withoutGlobalScopes()->whereIn('status', Invoice::OPEN)->where('due_date', '<=', $at->copy()->addDays(3)->toDateString())->orderBy('due_date')->get(['id', 'customer_id', 'due_date'])->unique('customer_id');
        foreach ($due as $invoice) {
            $habit = $this->habit[$invoice->customer_id] ?? null; // আবেদন থেকে আসা নতুন কাস্টমার নিজের মতো
            $overdue = $invoice->due_date->isPast();
            $pays = match ($habit) {
                'late' => $overdue && $this->w->chance(30),
                'stops' => $at->lt($stop) && $this->w->chance(35),
                null => false,
                default => $this->w->chance($overdue ? 80 : 40),
            };
            if ($pays) {
                $this->w->on($at->copy()->addMinutes(mt_rand(5, 600)), fn () => $this->pay($invoice->customer_id));
            }
        }
    }

    public function pay(int $id, ?string $method = null): void
    {
        $w = $this->w;
        $customer = Customer::withoutGlobalScopes()->findOrFail($id);
        $invoices = Invoice::withoutGlobalScopes()->where('customer_id', $id)->whereIn('status', Invoice::OPEN);
        if ($customer->status === 'left' || ! $invoices->exists()) {
            return;
        }
        if ($customer->reseller_id) {
            $reseller = $customer->reseller()->first();
            if ($reseller->balance + $reseller->credit_limit >= $invoices->sum('due')) {
                $w->as($reseller->user);
                $this->resellers->recharge($reseller, $customer);
            }

            return;
        }
        $amount = (float) $invoices->sum('due');
        if (($this->habit[$id] ?? '') === 'advance' && $w->chance(50)) {
            $amount += 2 * (float) $customer->services()->first()?->fee();
        }
        $branch = $customer->branch_id === $w->things['branch.0']->id ? 0 : 1;
        $method ??= $w->pick(['cash', 'cash', 'cash', 'cash', 'bkash', 'bkash', 'nagad', 'online', 'online', 'inbox', 'bank']);
        if ($method === 'cash') {
            // কখনো অর্ধেক দেয়
            $amount = $w->chance(6) && $amount > 400 ? floor($amount / 200) * 100 : $amount;
            $office = $w->chance(15);
            $by = $office ? $w->users['support'] : $w->users[$branch ? 'collector2' : 'collector'];
            $this->billing->pay($customer, $amount, 'cash', $by->id, null, null, null, $office ? $w->money('cash')->id : null);
        } elseif ($method === 'online') {
            $gateway = $w->pick(['bkash', 'bkash', 'nagad']);
            $trx = GatewayTransaction::create(['ref' => OnlinePaymentService::newRef(), 'gateway' => $gateway, 'sandbox' => false, 'purpose' => 'bill', 'source' => $w->pick(['portal', 'portal', 'quick_pay']), 'customer_id' => $id,
                'amount' => $amount, 'status' => 'initiated', 'gateway_payment_id' => 'DEMO'.$w->code(16), 'ip' => '203.0.113.'.mt_rand(2, 250)]);
            if ($w->chance(12)) {
                $this->online->complete($trx, GatewayResult::cancelled());
            } else {
                $this->online->complete($trx, GatewayResult::success('DM'.$w->code(8), $amount, $customer->mobile));
            }
        } elseif ($method === 'inbox') {
            $message = $this->inbox->receive($this->phone, 'bKash', "You have received Tk {$amount}.00 from {$customer->mobile}. Ref {$customer->code}. Fee Tk 0.00. Balance Tk ".mt_rand(5000, 60000).'.00. TrxID DM'.$w->code(8).' at '.now()->format('d/m/Y H:i'));
            if (in_array($message->status, ['new', 'matched'], true)) {
                $this->inbox->approve($message, $customer, $w->users['accountant']);
            }
        } else {
            $this->billing->pay($customer, $amount, $method, $w->users['accountant']->id, null, $method === 'bank' ? 'DEP-'.mt_rand(10000, 99999) : 'DM'.$w->code(8));
        }
    }

    private function topUps(): void
    {
        foreach ([0 => 9000, 1 => 7000] as $i => $amount) {
            $reseller = $this->w->things["reseller.{$i}"]->fresh();
            $this->w->as($this->w->users['accountant']);
            $this->resellers->topUp($reseller, $amount, $i ? 'bkash' : 'bank', $i ? 'DM'.$this->w->code(8) : 'DEP-'.mt_rand(1000, 9999), null, $i ? null : $this->w->money('bank')->id);
        }
    }

    // ── ব্যতিক্রম ────────────────────────────────────────

    private function leave(int $i): void
    {
        if ($id = $this->w->things["customer.{$i}"] ?? null) {
            $customer = Customer::withoutGlobalScopes()->find($id);
            $this->billing->setCustomerStatus($customer, 'left');
            $this->stock->takeBack($customer, $i % 8 < 5 ? 0 : 1);
        }
    }

    private function openInvoice(int $skip): ?Invoice
    {
        return Invoice::withoutGlobalScopes()->whereIn('status', Invoice::OPEN)->where('due', '>=', 500)->whereHas('customer', fn ($q) => $q->withoutGlobalScopes()->whereNull('reseller_id'))->orderBy('id')->skip($skip)->first();
    }

    private function waiver(string $end): void
    {
        $invoice = $this->openInvoice(['approved' => 0, 'rejected' => 1, 'pending' => 2][$end]);
        if (! $invoice) {
            return;
        }
        $w = $this->w;
        $w->as($w->users['support']);
        $customer = Customer::withoutGlobalScopes()->find($invoice->customer_id);
        /** @var ApprovalRequest $approval */
        $approval = $this->approvals->request('bill_waiver', min($invoice->due, 600), 'টানা কয়েক দিন লাইন বন্ধ ছিল, কাস্টমার মওকুফ চেয়েছেন', ['invoice' => $invoice->number], $invoice, $customer);
        if ($end !== 'pending') {
            $w->as($w->admin);
            $end === 'approved' ? $this->approvals->approve($approval, $w->admin, 'ঠিক আছে') : $this->approvals->reject($approval, $w->admin, 'এক দিনের বেশি বন্ধ ছিল না');
        }
    }

    private function wrongPayment(): void
    {
        if ($payment = Payment::withoutGlobalScopes()->where('method', 'cash')->where('status', 'verified')->whereHas('customer', fn ($q) => $q->withoutGlobalScopes()->whereNull('reseller_id'))->latest('id')->first()) {
            $this->billing->voidPayment($payment, 'ভুল কাস্টমারের নামে উঠেছিল', $this->w->users['accountant']->id);
        }
    }

    private function promise(): void
    {
        if ($service = CustomerService::withoutGlobalScopes()->where('status', 'suspended')->where('suspend_reason', 'due')->first()) {
            $this->billing->tempExtend($service, 3, 'বেতন পেয়ে দেবেন বলেছেন');
        }
    }

    private function refund(): void
    {
        $customer = Customer::withoutGlobalScopes()->where('balance', '<', -300)->whereNull('reseller_id')->first();
        if ($customer) {
            $this->vouchers->create('refund', ['date' => today()->toDateString(), 'amount' => 300, 'customer_id' => $customer->id, 'money_account_id' => $this->w->money('cash')->id, 'note' => 'অগ্রিমের কিছু টাকা ফেরত চেয়েছেন'], $this->w->admin);
        }
    }

    /** ইনবক্সে অপেক্ষায় থাকা, সন্দেহজনক ও টাকার নয় এমন SMS */
    /** রেফারেল ও কুপন — কে কাকে এনেছে, আর কোন কুপনে কার বিলে ছাড় পড়েছে */
    private function rewards(): void
    {
        $w = $this->w;
        $w->setting(ReferralSettings::GROUP, 'enabled', true);
        $w->setting(ReferralSettings::GROUP, 'reward_amount', 300);
        $w->setting(ReferralSettings::GROUP, 'reward_referred', 200);
        $w->setting(UpsellSettings::GROUP, 'enabled', true);
        $referrals = app(ReferralService::class);
        // পুরোনো কাস্টমাররা নতুন কাস্টমার এনেছেন: একজনের পুরস্কার বিলে বসেছে, একজনের পাওনা, একজনের অপেক্ষায়
        foreach ([[2, 50, 'applied'], [5, 54, 'earned'], [9, 58, 'pending']] as [$from, $to, $want]) {
            $referrer = $this->person($from);
            $referred = $this->person($to);
            if (! $referrer || ! $referred || Referral::where('referred_customer_id', $referred->id)->exists()) {
                continue;
            }
            $referrals->attach($referred, $referrals->codeFor($referrer));
            if ($want !== 'pending') {
                $referrals->onPayment($referred);
            }
            if ($want === 'applied') {
                $referrals->applyEarned($referrer->refresh());
            }
        }
        $this->coupons();
    }

    /** কয়েকটা কুপন, তার একটা ব্যবহারও হয়েছে */
    private function coupons(): void
    {
        $w = $this->w;
        $rows = [
            ['code' => 'EID25', 'type' => 'percent', 'value' => 25, 'max_uses' => 50, 'status' => 'active', 'note' => 'ঈদ অফার — এক মাসের বিলে ২৫% ছাড়'],
            ['code' => 'NEW300', 'type' => 'fixed', 'value' => 300, 'max_uses' => 0, 'status' => 'active', 'note' => 'নতুন সংযোগে ৩০০ টাকা ছাড়'],
            ['code' => 'WINTER10', 'type' => 'percent', 'value' => 10, 'max_uses' => 20, 'status' => 'inactive', 'note' => 'শীতের অফার (এখন বন্ধ)'],
        ];
        foreach ($rows as $row) {
            Coupon::create($row + ['used_count' => 0, 'starts_at' => $w->start, 'expires_at' => $w->now->copy()->addDays(45), 'created_by' => $w->admin->id]);
        }
        $invoice = Invoice::whereIn('status', Invoice::OPEN)->where('due', '>', 0)->orderByDesc('id')->first();
        $customer = $invoice ? Customer::withoutGlobalScopes()->find($invoice->customer_id) : null;
        if ($customer) {
            app(CouponService::class)->redeem($customer, 'EID25', $invoice);
        }
    }

    /** ডেমো কাস্টমার নম্বর ধরে */
    private function person(int $i): ?Customer
    {
        $id = $this->w->things["customer.{$i}"] ?? null;

        return $id ? Customer::withoutGlobalScopes()->find($id) : null;
    }

    private function smsInbox(): void
    {
        $w = $this->w;
        $this->inbox->receive($this->phone, 'bKash', 'You have received Tk 700.00 from '.$w->mobile(990).'. Ref bill. Fee Tk 0.00. Balance Tk 31,420.00. TrxID DM'.$w->code(8).' at '.now()->format('d/m/Y H:i'));
        $this->inbox->receive($this->phone, '+8801300000991', 'You have received Tk 5,000.00 from '.$w->mobile(991).'. TrxID DM'.$w->code(8));
        $this->inbox->receive($this->phone, 'Nagad', "Money Received.\nAmount: Tk 900.00\nSender: ".$w->mobile(20)."\nRef: N/A\nTxnID: DM".$w->code(6)."\nBalance: Tk 8,250.00");
        $this->inbox->receive($this->phone, 'bKash', 'Get 10% cashback on mobile recharge this week!');
    }

    /** @return array<int, int> service id => ONU এর serial id */
    public static function onuSerials(): array
    {
        return InventorySerial::query()->join('customer_devices', 'customer_devices.inventory_serial_id', '=', 'inventory_serials.id')->join('products', 'products.id', '=', 'inventory_serials.product_id')
            ->where('products.device_type', 'onu')->where('customer_devices.status', 'installed')->whereNotNull('customer_devices.customer_service_id')->pluck('inventory_serials.id', 'customer_devices.customer_service_id')->all();
    }
}
