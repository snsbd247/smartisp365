<?php

namespace App\Modules\Demo\Services\Parts;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CashCount;
use App\Modules\Accounts\Models\DedicatedClient;
use App\Modules\Accounts\Models\DedicatedInvoice;
use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Accounts\Models\Settlement;
use App\Modules\Accounts\Services\DedicatedBilling;
use App\Modules\Accounts\Services\Journal;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Accounts\Services\Wallets;
use App\Modules\Demo\Services\DemoWorld;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;

/** মূলধন, খরচ, হাতবদল, কালেক্টরের জমা, নগদ গোনা, ডেডিকেটেড ক্লায়েন্ট ও ভেন্ডরের মাসিক বিল */
final class Money
{
    private const LINKS = [
        ['গার্মেন্টস ভ্যালি লিমিটেড', 'হেড অফিস লিংক', 300, 300, 0, false, 5], ['সাভার মডেল হাসপাতাল', 'হাসপাতাল ভবন', 200, 320, 0, true, 0], ['নবদিগন্ত স্কুল অ্যান্ড কলেজ', 'ক্যাম্পাস লিংক', 80, 300, 1, false, 5],
    ];

    public function __construct(private DemoWorld $w, private VoucherService $vouchers, private Wallets $wallets, private DedicatedBilling $dedicated, private Journal $journal) {}

    public function build(): void
    {
        $w = $this->w;
        $first = $w->start->copy()->setTime(9, 5);
        $capital = Account::where('system_key', 'capital')->value('id');
        foreach (['bank' => 700000, 'cash' => 60000] as $type => $amount) {
            $w->on($first, fn () => $this->vouchers->create('income', ['date' => today()->toDateString(), 'amount' => $amount, 'account_id' => $capital, 'money_account_id' => $w->money($type)->id, 'payee' => 'মালিক', 'note' => 'ব্যবসায় মূলধন জমা'], $w->admin));
        }
        foreach (self::LINKS as $i => [$name, $link, $mbps, $rate, $b, $included, $ait]) {
            $w->on($first, function () use ($i, $name, $link, $mbps, $rate, $b, $included, $ait) {
                $client = $this->w->things["client.{$i}"] = DedicatedClient::create(['name' => $name, 'contact_person' => 'আইটি বিভাগ', 'mobile' => $this->w->mobile(750 + $i), 'email' => "client{$i}@example.com", 'address' => $this->w->things["branch.{$b}"]->address,
                    'bin' => '00000000'.$i.'-0000', 'branch_id' => $this->w->things["branch.{$b}"]->id, 'vat_rate' => 5, 'vat_included' => $included, 'ait_rate' => $ait, 'due_days' => 15]);
                $client->links()->create(['name' => $link, 'mbps' => $mbps, 'rate' => $rate, 'start_date' => today()->subMonths(2)]);
            });
        }
        // লিংকের স্পিড মাঝপথে বেড়েছে
        $w->on($w->start->copy()->addMonths(2)->setTime(12, 0), fn () => $this->w->things['client.0']->links()->create(['name' => 'ফ্যাক্টরি-২ লিংক', 'mbps' => 100, 'rate' => 290, 'start_date' => today()->addDays(9)]));
        $w->monthly(1, '01:30', fn () => Artisan::call('accounts:monthly'));
        $w->monthly(14, '13:00', fn () => $this->clientsPay());
        $w->monthly(1, '11:00', fn () => $this->expense('6110', 12000, 'bank', 'অফিস ভাড়া', 'বাড়িওয়ালা'));
        $w->monthly(8, '12:30', fn () => $this->expense('6120', mt_rand(1800, 3200), 'cash', 'বিদ্যুৎ বিল', 'পল্লী বিদ্যুৎ'));
        $w->monthly(10, '16:30', fn () => $this->expense('6160', mt_rand(900, 1600), 'mobile', 'মোবাইল ও SMS', null));
        $w->monthly(6, '10:45', fn () => $this->expense('6150', mt_rand(1500, 3500), 'cash', 'লিফলেট ও মাইকিং', 'শাপলা প্রিন্টার্স'));
        for ($day = $w->start->copy()->addDays(2); $day->lt($w->now); $day->addDays(4)) {
            $w->on($day->copy()->setTime(18, 15), fn () => mt_rand(0, 1) ? $this->expense('6130', mt_rand(150, 600), 'cash', 'টেকনিশিয়ানের যাতায়াত ও তেল', null) : $this->expense('6170', mt_rand(120, 450), 'cash', 'চা-নাস্তা ও স্টেশনারি', null));
        }
        // অনুমোদনের অপেক্ষায় বড় খরচ
        $w->on($w->now->copy()->subHours(30), function () {
            $by = $this->w->as($this->w->users['manager']);
            $this->vouchers->create('expense', ['date' => today()->toDateString(), 'amount' => 18500, 'account_id' => Account::where('code', '6140')->value('id'), 'money_account_id' => $this->w->money('cash')->id, 'payee' => 'পাওয়ার সলিউশন', 'note' => 'সাভার POP এর UPS ব্যাটারি বদল'], $by);
        });
        for ($day = $w->start->copy()->next(Carbon::THURSDAY); $day->lt($w->now); $day->addWeek()) {
            $w->on($day->copy()->setTime(20, 10), fn ($at) => $this->handOver($at));
        }
        $w->monthly(27, '19:00', fn () => $this->toBank());
        $w->monthly(28, '19:30', fn () => $this->count());
    }

    private function expense(string $code, float $amount, string $from, string $note, ?string $payee): void
    {
        $this->w->as($this->w->users['accountant']);
        $this->vouchers->create('expense', ['date' => today()->toDateString(), 'amount' => $amount, 'account_id' => Account::where('code', $code)->value('id'), 'money_account_id' => $this->w->money($from)->id, 'payee' => $payee, 'note' => $note], $this->w->admin);
    }

    private function clientsPay(): void
    {
        foreach ([0, 1, 2] as $i) {
            $client = $this->w->things["client.{$i}"]->fresh();
            $invoice = DedicatedInvoice::where('dedicated_client_id', $client->id)->whereIn('status', DedicatedInvoice::OPEN)->orderBy('id')->first();
            if (! $invoice || ($i === 2 && $invoice->created_at->gt(now()->subDays(30)))) { // স্কুল এক মাস দেরিতে দেয়
                continue;
            }
            $this->dedicated->challan($invoice);
            $ait = round($invoice->subtotal * $client->ait_rate / 100, 2);
            $this->dedicated->pay($client, ['date' => today()->toDateString(), 'amount' => round($invoice->due - $ait, 2), 'ait' => $ait, 'method' => 'bank', 'money_account_id' => $this->w->money('bank')->id, 'reference' => 'CHQ-'.mt_rand(100000, 999999)]);
        }
    }

    /** কালেক্টর সপ্তাহে একবার অফিসে জমা দেয়; শেষেরটা এখনো গ্রহণ হয়নি */
    private function handOver(Carbon $at): void
    {
        foreach (['collector', 'collector2'] as $key) {
            $user = $this->w->as($this->w->users[$key]);
            $amount = floor($this->wallets->balance($user->id) / 100) * 100;
            if ($amount <= 0) {
                continue;
            }
            $settlement = $this->wallets->request($user, $amount, null);
            if ($at->lt($this->w->now->copy()->subWeek())) {
                $this->w->on($at->copy()->addMinutes(50), function () use ($settlement, $amount) {
                    $by = $this->w->as($this->w->users['accountant']);
                    $this->wallets->approve(Settlement::findOrFail($settlement->id), $this->w->money('cash'), $amount, $by, null);
                });
            }
        }
    }

    private function balance(MoneyAccount $money): float
    {
        return $this->journal->balance($money->account_id);
    }

    private function toBank(): void
    {
        $by = $this->w->as($this->w->users['accountant']);
        foreach (MoneyAccount::whereIn('type', ['cash', 'mobile', 'gateway'])->orderBy('id')->get() as $money) {
            $extra = floor(($this->balance($money) - ($money->type === 'cash' ? 15000 : 1000)) / 500) * 500;
            if ($extra >= 2000) {
                $this->vouchers->create('transfer', ['date' => today()->toDateString(), 'amount' => $extra, 'money_account_id' => $money->id, 'to_money_account_id' => $this->w->money('bank')->id,
                    'fee' => $money->type === 'cash' ? 0 : round($extra * 0.0149, 2), 'note' => 'ব্যাংকে জমা'], $by);
            }
        }
    }

    private function count(): void
    {
        $system = round($this->balance($this->w->money('cash')), 2);
        CashCount::create(['money_account_id' => $this->w->money('cash')->id, 'date' => today()->toDateString(), 'system_balance' => $system, 'counted' => $system, 'difference' => 0, 'note' => 'মাস শেষের গোনা, মিলেছে', 'created_by' => $this->w->users['accountant']->id]);
    }
}
