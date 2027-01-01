<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\DedicatedClient;
use App\Modules\Accounts\Models\DedicatedInvoice;
use App\Modules\Accounts\Models\DedicatedPayment;
use App\Modules\Accounts\Models\JournalEntry;
use App\Modules\Accounts\Models\JournalLine;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Inventory\Models\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * হিসাবের রিপোর্ট; সবই জার্নাল লাইন থেকে। কাঠামো অন্য রিপোর্টের মতো (columns, rows, totals, summary),
 * সাথে সারির `kind`: head = শিরোনাম, sub = উপমোট, total = মোট; `label` = প্যানেলে অনুবাদের key; account_id থাকলে খতিয়ানের লিংক।
 * ব্রাঞ্চের ইউজার শুধু নিজের ব্রাঞ্চের এন্ট্রি দেখে।
 */
class AccountReports
{
    public const KEYS = ['pl', 'balance', 'cashflow', 'months', 'trial', 'ledger', 'daybook', 'vat', 'vat91', 'ait'];

    public const TITLES = ['trial' => 'রেওয়ামিল (Trial Balance)', 'pl' => 'লাভ-ক্ষতি (P&L)', 'balance' => 'ব্যালেন্স শিট', 'cashflow' => 'ক্যাশ ফ্লো',
        'ledger' => 'খতিয়ান (Ledger)', 'daybook' => 'দৈনিক জাবেদা (Day Book)', 'months' => 'মাসভিত্তিক আয়-ব্যয়', 'vat' => 'VAT রিপোর্ট',
        'vat91' => 'মূসক-৯.১ পূরণের সারাংশ', 'ait' => 'উৎসে কাটা কর (AIT)'];

    private const EXPENSE_GROUPS = ['direct' => 'সরাসরি খরচ', 'operating' => 'অফিস ও পরিচালনার খরচ'];

    private const BALANCE_GROUPS = ['cash' => 'নগদ ও ব্যাংক', 'current' => 'চলতি সম্পদ', 'fixed' => 'স্থায়ী সম্পদ'];

    private ?int $branch = null;

    /** $p: from, to, branch_id, account_id */
    public function build(string $key, array $p, ?User $user): array
    {
        $this->branch = $user?->branch_id ?? ($p['branch_id'] ?? null);

        return ['key' => $key, 'title' => self::TITLES[$key]] + $this->{$key}($p) + ['period' => null, 'as_of' => null, 'totals' => null, 'summary' => []];
    }

    // ── রেওয়ামিল ────────────────────────────────

    private function trial(array $p): array
    {
        $to = $this->to($p);
        $sums = $this->sums(null, $to);
        $rows = Account::orderBy('code')->get()->map(function (Account $a) use ($sums) {
            $net = $sums[$a->id] ?? 0.0;

            return ['account_id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'debit' => $net > 0 ? $net : null, 'credit' => $net < 0 ? -$net : null];
        })->filter(fn ($r) => $r['debit'] || $r['credit'])->values();

        return [
            'columns' => [$this->col('code', 'কোড'), $this->col('name', 'খাত'), $this->col('debit', 'ডেবিট', 'money'), $this->col('credit', 'ক্রেডিট', 'money')],
            'rows' => $rows->all(), 'as_of' => $to->toDateString(),
            'totals' => ['debit' => round((float) $rows->sum('debit'), 2), 'credit' => round((float) $rows->sum('credit'), 2)],
        ];
    }

    // ── লাভ-ক্ষতি ────────────────────────────────

    private function pl(array $p): array
    {
        [$from, $to] = $this->period($p);
        $sums = $this->sums($from, $to);
        $accounts = Account::whereIn('type', ['income', 'expense'])->orderBy('code')->get();
        $rows = [];
        $line = fn (Account $a, float $v) => ['account_id' => $a->id, 'name' => $a->name, 'amount' => $v];

        $rows[] = ['kind' => 'head', 'label' => 'income', 'name' => 'আয়'];
        $income = 0.0;
        foreach ($accounts->where('type', 'income') as $a) {
            if ($v = round(-($sums[$a->id] ?? 0), 2)) {
                $rows[] = $line($a, $v);
                $income += $v;
            }
        }
        $rows[] = ['kind' => 'sub', 'label' => 'income_total', 'name' => 'মোট আয়', 'amount' => round($income, 2)];
        $left = $income;
        $expense = 0.0;
        foreach (self::EXPENSE_GROUPS as $group => $label) {
            $rows[] = ['kind' => 'head', 'label' => $group, 'name' => $label];
            $sum = 0.0;
            foreach ($accounts->where('type', 'expense')->filter(fn ($a) => ($a->subtype === 'direct') === ($group === 'direct')) as $a) {
                if ($v = round($sums[$a->id] ?? 0, 2)) {
                    $rows[] = $line($a, $v);
                    $sum += $v;
                }
            }
            $rows[] = ['kind' => 'sub', 'label' => "{$group}_total", 'name' => "মোট {$label}", 'amount' => round($sum, 2)];
            $left -= $sum;
            $expense += $sum;
            if ($group === 'direct') {
                $rows[] = ['kind' => 'total', 'label' => 'gross', 'name' => 'মোট লাভ (Gross Profit)', 'amount' => round($left, 2)];
            }
        }
        $rows[] = ['kind' => 'total', 'label' => $left < 0 ? 'net_loss' : 'net_profit', 'name' => $left < 0 ? 'নিট ক্ষতি' : 'নিট লাভ', 'amount' => round($left, 2)];

        return ['columns' => [$this->col('name', 'বিবরণ'), $this->col('amount', 'টাকা', 'money')], 'rows' => $rows, 'period' => $this->dates($from, $to),
            'summary' => ['income' => round($income, 2), 'expense' => round($expense, 2), 'profit' => round($left, 2)]];
    }

    // ── ব্যালেন্স শিট ──────────────────────────────

    private function balance(array $p): array
    {
        $to = $this->to($p);
        $sums = $this->sums(null, $to);
        $accounts = Account::orderBy('code')->get();
        $rows = [];
        $section = function (string $key, string $label, Collection $list, int $sign) use (&$rows, $sums): float {
            $total = 0.0;
            $lines = [];
            foreach ($list as $a) {
                if ($v = round($sign * ($sums[$a->id] ?? 0), 2)) {
                    $lines[] = ['account_id' => $a->id, 'name' => $a->name, 'amount' => $v];
                    $total += $v;
                }
            }
            if ($lines) {
                array_push($rows, ['kind' => 'head', 'label' => $key, 'name' => $label], ...$lines, ...[['kind' => 'sub', 'label' => "{$key}_total", 'name' => "মোট {$label}", 'amount' => round($total, 2)]]);
            }

            return $total;
        };
        $assets = 0.0;
        foreach (self::BALANCE_GROUPS as $group => $label) {
            $assets += $section($group, $label, $accounts->where('type', 'asset')->filter(fn ($a) => ($a->subtype ?? 'current') === $group), 1);
        }
        $rows[] = ['kind' => 'total', 'label' => 'assets_total', 'name' => 'মোট সম্পদ', 'amount' => round($assets, 2)];
        $liabilities = $section('liabilities', 'দেনা', $accounts->where('type', 'liability'), -1);
        $profit = round(-$accounts->whereIn('type', ['income', 'expense'])->sum(fn ($a) => $sums[$a->id] ?? 0), 2);
        $rows[] = ['kind' => 'head', 'label' => 'equity', 'name' => 'মালিকের অংশ'];
        $equity = 0.0;
        foreach ($accounts->where('type', 'equity') as $a) {
            if ($v = round(-($sums[$a->id] ?? 0), 2)) {
                $rows[] = ['account_id' => $a->id, 'name' => $a->name, 'amount' => $v];
                $equity += $v;
            }
        }
        $rows[] = ['label' => $profit < 0 ? 'loss_so_far' : 'profit_so_far', 'name' => $profit < 0 ? 'এ পর্যন্ত মোট ক্ষতি' : 'এ পর্যন্ত মোট লাভ', 'amount' => $profit];
        $equity += $profit;
        $rows[] = ['kind' => 'sub', 'label' => 'equity_total', 'name' => 'মোট মালিকের অংশ', 'amount' => round($equity, 2)];
        $rows[] = ['kind' => 'total', 'label' => 'liabilities_equity_total', 'name' => 'মোট দেনা ও মালিকের অংশ', 'amount' => round($liabilities + $equity, 2)];

        return ['columns' => [$this->col('name', 'বিবরণ'), $this->col('amount', 'টাকা', 'money')], 'rows' => $rows, 'as_of' => $to->toDateString(),
            'summary' => ['assets' => round($assets, 2), 'liabilities' => round($liabilities, 2), 'equity' => round($equity, 2)]];
    }

    // ── ক্যাশ ফ্লো ────────────────────────────────

    /** হিসাব ধরে ঢোকা ও বের হওয়া, তারপর কোন খাত থেকে এলো বা কোথায় গেল */
    private function cashflow(array $p): array
    {
        [$from, $to] = $this->period($p);
        $cash = Account::where('type', 'asset')->where('subtype', 'cash')->orderBy('code')->get();
        $ids = $cash->pluck('id')->all();
        $opening = $this->sums(null, $from->copy()->subDay(), $ids);
        $moves = $this->lines()->whereIn('account_id', $ids)->where('date', '>=', $from->toDateString())->where('date', '<=', $to->toDateString())
            ->groupBy('account_id')->selectRaw('account_id, SUM(debit) AS d, SUM(credit) AS c')->get()->keyBy('account_id');
        $rows = [['kind' => 'head', 'label' => 'by_account', 'name' => 'হিসাব অনুযায়ী']];
        $total = ['opening' => 0.0, 'in' => 0.0, 'out' => 0.0, 'closing' => 0.0];
        foreach ($cash as $a) {
            $row = ['opening' => $opening[$a->id] ?? 0.0, 'in' => round((float) ($moves[$a->id]->d ?? 0), 2), 'out' => round((float) ($moves[$a->id]->c ?? 0), 2)];
            $row['closing'] = round($row['opening'] + $row['in'] - $row['out'], 2);
            if (array_filter($row)) {
                $rows[] = ['account_id' => $a->id, 'name' => $a->name] + $row;
                foreach ($total as $k => $v) {
                    $total[$k] = round($v + $row[$k], 2);
                }
            }
        }
        $rows[] = ['kind' => 'sub', 'label' => 'total', 'name' => 'মোট'] + $total;

        // অন্য পাশের খাত: নগদ ছোঁয়া এন্ট্রিগুলোর বাকি লাইন (হিসাব থেকে হিসাবে সরানো টাকা এতে আসে না)
        $entries = JournalLine::query()->whereIn('account_id', $ids)->where('date', '>=', $from->toDateString())->where('date', '<=', $to->toDateString())->select('journal_entry_id');
        $others = $this->lines()->whereIn('journal_entry_id', $entries)->whereNotIn('account_id', $ids)->groupBy('account_id')
            ->selectRaw('account_id, SUM(credit) - SUM(debit) AS net')->pluck('net', 'account_id')->map(fn ($v) => round((float) $v, 2));
        $names = Account::whereIn('id', $others->keys())->pluck('name', 'id');
        foreach ([[1, 'টাকা এসেছে যেখান থেকে', 'in'], [-1, 'টাকা গেছে যেখানে', 'out']] as [$sign, $label, $column]) {
            $side = $others->filter(fn ($v) => $v * $sign > 0)->map(fn ($v) => abs($v))->sortDesc();
            if ($side->isEmpty()) {
                continue;
            }
            $rows[] = ['kind' => 'head', 'label' => $column === 'in' ? 'came_from' : 'went_to', 'name' => $label];
            foreach ($side as $id => $v) {
                $rows[] = ['account_id' => $id, 'name' => $names[$id], $column => $v];
            }
            $rows[] = ['kind' => 'sub', 'label' => 'total', 'name' => 'মোট', $column => round($side->sum(), 2)];
        }

        return [
            'columns' => [$this->col('name', 'হিসাব / খাত'), $this->col('opening', 'শুরুতে', 'money'), $this->col('in', 'ঢুকেছে', 'money'), $this->col('out', 'বের হয়েছে', 'money'), $this->col('closing', 'শেষে', 'money')],
            'rows' => $rows, 'period' => $this->dates($from, $to), 'summary' => $total,
        ];
    }

    // ── খতিয়ান ────────────────────────────────

    private function ledger(array $p): array
    {
        [$from, $to] = $this->period($p);
        $account = Account::findOrFail($p['account_id'] ?? app(Journal::class)->id('receivable'));
        $sign = in_array($account->type, Account::DEBIT_TYPES, true) ? 1 : -1;
        $running = $opening = round($sign * ($this->sums(null, $from->copy()->subDay(), [$account->id])[$account->id] ?? 0), 2);
        $lines = $this->lines()->with('entry:id,entry_no,narration,type')->where('account_id', $account->id)
            ->where('date', '>=', $from->toDateString())->where('date', '<=', $to->toDateString())->orderBy('date')->orderBy('id')->limit(5000)->get();
        $parties = self::parties($lines);
        $rows = [['kind' => 'head', 'label' => 'opening', 'narration' => 'শুরুর ব্যালেন্স', 'balance' => $opening]];
        foreach ($lines as $l) {
            $running = round($running + $sign * ($l->debit - $l->credit), 2);
            $rows[] = ['entry_id' => $l->journal_entry_id, 'date' => $l->date->toDateString(), 'entry_no' => $l->entry?->entry_no, 'narration' => $l->entry?->narration,
                'party' => $parties["{$l->party_type}:{$l->party_id}"] ?? null, 'debit' => $l->debit ?: null, 'credit' => $l->credit ?: null, 'balance' => $running];
        }

        return [
            'title' => "খতিয়ান — {$account->name}", 'account' => $account->only(['id', 'code', 'name', 'type']),
            'columns' => [$this->col('date', 'তারিখ', 'date'), $this->col('entry_no', 'এন্ট্রি'), $this->col('narration', 'বিবরণ'), $this->col('party', 'কার'),
                $this->col('debit', 'ডেবিট', 'money'), $this->col('credit', 'ক্রেডিট', 'money'), $this->col('balance', 'ব্যালেন্স', 'money')],
            'rows' => $rows, 'period' => $this->dates($from, $to), 'summary' => ['opening' => $opening, 'closing' => $running],
            'totals' => ['debit' => round((float) $lines->sum('debit'), 2), 'credit' => round((float) $lines->sum('credit'), 2), 'balance' => $running],
        ];
    }

    // ── জাবেদা ────────────────────────────────

    private function daybook(array $p): array
    {
        [$from, $to] = [isset($p['from']) ? Carbon::parse($p['from']) : today(), $this->to($p)];
        $entries = JournalEntry::with('lines.account:id,name')->when($this->branch, fn ($q, $b) => $q->where('branch_id', $b))
            ->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->orderBy('date')->orderBy('id')->limit(3000)->get();
        $parties = self::parties($entries->flatMap->lines);
        $rows = [];
        foreach ($entries as $entry) {
            foreach ($entry->lines->sortByDesc('debit')->values() as $i => $l) {
                $party = $parties["{$l->party_type}:{$l->party_id}"] ?? null;
                $rows[] = ['entry_id' => $entry->id, 'date' => $i === 0 ? $entry->date->toDateString() : null, 'entry_no' => $i === 0 ? $entry->entry_no : null,
                    'narration' => $i === 0 ? $entry->narration : null, 'name' => $l->account->name.($party ? " ({$party})" : ''), 'debit' => $l->debit ?: null, 'credit' => $l->credit ?: null];
            }
        }
        $rows = collect($rows);

        return [
            'columns' => [$this->col('date', 'তারিখ', 'date'), $this->col('entry_no', 'এন্ট্রি'), $this->col('narration', 'বিবরণ'), $this->col('name', 'খাত'),
                $this->col('debit', 'ডেবিট', 'money'), $this->col('credit', 'ক্রেডিট', 'money')],
            'rows' => $rows->all(), 'period' => $this->dates($from, $to),
            'totals' => ['debit' => round((float) $rows->sum('debit'), 2), 'credit' => round((float) $rows->sum('credit'), 2)],
        ];
    }

    // ── মাসভিত্তিক আয়-ব্যয় ─────────────────────────

    private function months(array $p): array
    {
        $to = $this->to($p)->startOfMonth();
        $from = isset($p['from']) ? Carbon::parse($p['from'])->startOfMonth()->max($to->copy()->subMonths(35)) : $to->copy()->subMonths(11);
        $types = Account::whereIn('type', ['income', 'expense'])->pluck('type', 'id');
        $sums = [];
        $this->lines()->whereIn('account_id', $types->keys())->where('date', '>=', $from->toDateString())->where('date', '<=', $to->copy()->endOfMonth()->toDateString())
            ->groupBy('account_id', 'date')->selectRaw('account_id, date, SUM(debit) - SUM(credit) AS net')->get()
            ->each(function ($r) use (&$sums, $types) {
                $month = substr((string) $r->getRawOriginal('date'), 0, 7);
                $type = $types[$r->account_id];
                $sums[$month][$type] = ($sums[$month][$type] ?? 0) + ($type === 'income' ? -$r->net : $r->net);
            });
        $rows = [];
        for ($m = $from->copy(); $m->lte($to); $m->addMonth()) {
            $s = $sums[$m->format('Y-m')] ?? [];
            [$income, $expense] = [round($s['income'] ?? 0, 2), round($s['expense'] ?? 0, 2)];
            $rows[] = ['month' => $m->format('Y-m'), 'income' => $income, 'expense' => $expense, 'profit' => round($income - $expense, 2)];
        }
        $rows = collect($rows);

        return [
            'columns' => [$this->col('month', 'মাস', 'month'), $this->col('income', 'আয়', 'money'), $this->col('expense', 'খরচ', 'money'), $this->col('profit', 'লাভ', 'money')],
            'rows' => $rows->all(), 'period' => $this->dates($from, $to->copy()->endOfMonth()),
            'totals' => ['income' => round($rows->sum('income'), 2), 'expense' => round($rows->sum('expense'), 2), 'profit' => round($rows->sum('profit'), 2)],
        ];
    }

    // ── VAT ────────────────────────────────

    /** VAT থাকা সব বিল, আর এই সময়ে VAT খাতে কত উঠল ও জমা দেওয়া হলো */
    private function vat(array $p): array
    {
        [$from, $to] = $this->period($p);
        $between = fn (Builder $q, string $column) => $q->whereDate($column, '>=', $from->toDateString())->whereDate($column, '<=', $to->toDateString());
        $rows = $between(Invoice::withoutGlobalScopes()->with(['customer' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'code', 'name'])])->where('vat', '>', 0)->where('status', '!=', 'cancelled'), 'created_at')
            ->when($this->branch, fn ($q, $b) => $q->whereIn('customer_id', Customer::withoutGlobalScopes()->where('branch_id', $b)->select('id')))->get()
            ->map(fn (Invoice $i) => ['date' => $i->created_at->toDateString(), 'number' => $i->number, 'challan_no' => null, 'client' => trim("{$i->customer?->code} {$i->customer?->name}"), 'bin' => null,
                'net' => round($i->total - $i->vat, 2), 'vat' => $i->vat, 'total' => $i->total])
            ->concat($between(DedicatedInvoice::with('client')->where('vat', '>', 0)->where('status', '!=', 'cancelled'), 'issue_date')
                ->when($this->branch, fn ($q, $b) => $q->whereHas('client', fn ($c) => $c->where('branch_id', $b)))->get()
                ->map(fn (DedicatedInvoice $i) => ['date' => $i->issue_date->toDateString(), 'number' => $i->number, 'challan_no' => $i->challan_no, 'client' => $i->client->name, 'bin' => $i->client->bin,
                    'net' => round($i->subtotal - $i->discount, 2), 'vat' => $i->vat, 'total' => $i->total]))
            ->sortBy('date')->values();
        $account = app(Journal::class)->id('vat_payable');
        $move = $between($this->lines()->where('account_id', $account), 'date')->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return [
            'columns' => [$this->col('date', 'তারিখ', 'date'), $this->col('number', 'বিল'), $this->col('challan_no', 'মূসক-৬.৩'), $this->col('client', 'গ্রাহক'), $this->col('bin', 'BIN'),
                $this->col('net', 'VAT ছাড়া দাম', 'money'), $this->col('vat', 'VAT', 'money'), $this->col('total', 'মোট', 'money')],
            'rows' => $rows->all(), 'period' => $this->dates($from, $to),
            'totals' => ['net' => round($rows->sum('net'), 2), 'vat' => round($rows->sum('vat'), 2), 'total' => round($rows->sum('total'), 2)],
            'summary' => ['opening' => round(-($this->sums(null, $from->copy()->subDay(), [$account])[$account] ?? 0), 2), 'added' => round((float) $move->c, 2), 'paid' => round((float) $move->d, 2),
                'closing' => round(-($this->sums(null, $to, [$account])[$account] ?? 0), 2)],
        ];
    }

    /**
     * মূসক-৯.১ দাখিলপত্র পূরণের সারাংশ: সময়কালের সরবরাহ ও তার ভ্যাট, ক্রয়, আর ভ্যাট হিসাবের ওঠা-নামা।
     * ঘর নম্বর ইচ্ছে করে দেওয়া হয়নি — ফরমের ঘর মিলিয়ে নেওয়ার দায়িত্ব যিনি দাখিল করবেন তাঁর।
     */
    private function vat91(array $p): array
    {
        [$from, $to] = $this->period($p);
        $between = fn (Builder $q, string $column) => $q->whereDate($column, '>=', $from->toDateString())->whereDate($column, '<=', $to->toDateString());
        $branch = $this->branch;

        $invoices = $between(Invoice::withoutGlobalScopes()->where('status', '!=', 'cancelled'), 'created_at')
            ->when($branch, fn ($q, $b) => $q->whereIn('customer_id', Customer::withoutGlobalScopes()->where('branch_id', $b)->select('id')))
            ->selectRaw('COALESCE(SUM(total), 0) AS total, COALESCE(SUM(vat), 0) AS vat')->first();
        $dedicated = $between(DedicatedInvoice::where('status', '!=', 'cancelled'), 'issue_date')
            ->when($branch, fn ($q, $b) => $q->whereHas('client', fn ($c) => $c->where('branch_id', $b)))
            ->selectRaw('COALESCE(SUM(total), 0) AS total, COALESCE(SUM(vat), 0) AS vat')->first();
        $vatFree = $between(Invoice::withoutGlobalScopes()->where('status', '!=', 'cancelled')->where('vat', '<=', 0), 'created_at')
            ->when($branch, fn ($q, $b) => $q->whereIn('customer_id', Customer::withoutGlobalScopes()->where('branch_id', $b)->select('id')))
            ->selectRaw('COALESCE(SUM(total), 0) AS total')->value('total');

        $line = fn (string $name, float $value, float $vat = 0.0, array $extra = []) => $extra + ['name' => $name, 'value' => round($value, 2), 'vat' => round($vat, 2)];
        $netOf = fn ($row) => round((float) $row->total - (float) $row->vat, 2);

        $purchase = $between($this->lines()->whereIn('account_id', Account::where('type', 'expense')->select('id')), 'date')
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) AS net')->value('net');

        $account = app(Journal::class)->id('vat_payable');
        $move = $between($this->lines()->where('account_id', $account), 'date')
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();
        $opening = round(-($this->sums(null, $from->copy()->subDay(), [$account])[$account] ?? 0), 2);
        $closing = round(-($this->sums(null, $to, [$account])[$account] ?? 0), 2);

        $supplyValue = $netOf($invoices) + $netOf($dedicated);
        $supplyVat = (float) $invoices->vat + (float) $dedicated->vat;

        $rows = [
            ['kind' => 'head', 'label' => 'supply', 'name' => 'সরবরাহ (বিক্রয়)'],
            $line('ইন্টারনেট ও সার্ভিসের বিল', $netOf($invoices), (float) $invoices->vat),
            $line('ডেডিকেটেড ব্যান্ডউইথের বিল', $netOf($dedicated), (float) $dedicated->vat),
            $line('যে বিলে ভ্যাট বসেনি', round((float) $vatFree, 2)),
            ['kind' => 'sub', 'label' => 'total'] + $line('মোট সরবরাহ ও প্রদেয় ভ্যাট', $supplyValue, $supplyVat),
            ['kind' => 'head', 'label' => 'purchase', 'name' => 'ক্রয় ও খরচ'],
            $line('সময়কালের মোট খরচ (ভ্যাট চালান আলাদা রাখা নেই, তাই রেয়াত ০)', round((float) $purchase, 2)),
            ['kind' => 'head', 'label' => 'account', 'name' => 'ভ্যাট হিসাব'],
            $line('সময়কালের শুরুতে সরকারকে দিতে হতো', $opening),
            $line('সময়কালে যোগ হয়েছে', 0, round((float) $move->c, 2)),
            $line('সময়কালে জমা দেওয়া হয়েছে', 0, round((float) $move->d, 2)),
            ['kind' => 'sub', 'label' => 'total'] + $line('সময়কালের শেষে সরকারকে দিতে হবে', 0, $closing),
        ];

        return [
            'columns' => [$this->col('name', 'বিবরণ'), $this->col('value', 'ভ্যাট ছাড়া মূল্য', 'money'), $this->col('vat', 'ভ্যাট', 'money')],
            'rows' => $rows, 'period' => $this->dates($from, $to),
            'summary' => ['supply' => round($supplyValue, 2), 'vat' => round($supplyVat, 2), 'paid' => round((float) $move->d, 2), 'closing' => $closing],
        ];
    }

    /** ক্লায়েন্ট উৎসে যে কর (AIT) কেটে রেখেছে: রসিদভিত্তিক তালিকা ও হিসাবের ব্যালেন্স */
    private function ait(array $p): array
    {
        [$from, $to] = $this->period($p);
        $payments = DedicatedPayment::with('client:id,name,bin')->where('status', 'valid')->where('ait', '>', 0)
            ->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())
            ->when($this->branch, fn ($q, $b) => $q->whereHas('client', fn ($c) => $c->where('branch_id', $b)))
            ->orderBy('date')->orderBy('id')->get();
        $rows = $payments->map(fn (DedicatedPayment $pay) => [
            'date' => $pay->date->toDateString(), 'receipt_no' => $pay->receipt_no, 'client' => $pay->client?->name, 'bin' => $pay->client?->bin,
            'amount' => round($pay->amount, 2), 'ait' => round($pay->ait, 2), 'total' => round($pay->amount + $pay->ait, 2),
        ])->all();

        $account = app(Journal::class)->id('ait');
        $opening = round($this->sums(null, $from->copy()->subDay(), [$account])[$account] ?? 0, 2);
        $closing = round($this->sums(null, $to, [$account])[$account] ?? 0, 2);

        return [
            'columns' => [$this->col('date', 'তারিখ', 'date'), $this->col('receipt_no', 'রসিদ'), $this->col('client', 'গ্রাহক'), $this->col('bin', 'BIN'),
                $this->col('amount', 'হাতে এসেছে', 'money'), $this->col('ait', 'উৎসে কাটা কর', 'money'), $this->col('total', 'মোট', 'money')],
            'rows' => $rows, 'period' => $this->dates($from, $to),
            'totals' => ['amount' => round($payments->sum('amount'), 2), 'ait' => round($payments->sum('ait'), 2), 'total' => round($payments->sum('amount') + $payments->sum('ait'), 2)],
            'summary' => ['opening' => $opening, 'added' => round($payments->sum('ait'), 2), 'closing' => $closing],
        ];
    }

    // ────────────────────────────────

    /** জার্নাল লাইনের পক্ষের নাম: "customer:5" → "C-1005 করিম" */
    public static function parties(iterable $lines): array
    {
        $names = [];
        foreach (collect($lines)->filter(fn ($l) => $l->party_id)->groupBy('party_type') as $type => $group) {
            $ids = $group->pluck('party_id')->unique();
            $found = match ($type) {
                'user' => User::withTrashed()->whereIn('id', $ids)->pluck('name', 'id'),
                'customer' => Customer::withoutGlobalScopes()->whereIn('id', $ids)->get(['id', 'code', 'name'])->mapWithKeys(fn ($c) => [$c->id => "{$c->code} {$c->name}"]),
                'reseller' => Reseller::withoutGlobalScopes()->whereIn('id', $ids)->pluck('name', 'id'),
                'vendor' => Vendor::whereIn('id', $ids)->pluck('name', 'id'),
                'dedicated' => DedicatedClient::whereIn('id', $ids)->pluck('name', 'id'),
                'employee' => Employee::withoutGlobalScopes()->whereIn('id', $ids)->pluck('name', 'id'),
                default => collect(),
            };
            foreach ($found as $id => $name) {
                $names["{$type}:{$id}"] = $name;
            }
        }

        return $names;
    }

    /** খাত ধরে debit − credit */
    private function sums(?Carbon $from, Carbon $to, ?array $accounts = null): array
    {
        return $this->lines()->when($accounts, fn ($q, $ids) => $q->whereIn('account_id', $ids))
            ->when($from, fn ($q) => $q->where('date', '>=', $from->toDateString()))->where('date', '<=', $to->toDateString())
            ->groupBy('account_id')->selectRaw('account_id, SUM(debit) - SUM(credit) AS net')->pluck('net', 'account_id')->map(fn ($v) => round((float) $v, 2))->all();
    }

    private function lines(): Builder
    {
        return JournalLine::query()->when($this->branch, fn ($q, $b) => $q->where('branch_id', $b));
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function period(array $p): array
    {
        return [isset($p['from']) ? Carbon::parse($p['from']) : now()->startOfMonth(), $this->to($p)];
    }

    private function to(array $p): Carbon
    {
        return isset($p['to']) ? Carbon::parse($p['to']) : today();
    }

    private function dates(Carbon $from, Carbon $to): array
    {
        return ['from' => $from->toDateString(), 'to' => $to->toDateString()];
    }

    private function col(string $key, string $label, string $type = 'text'): array
    {
        return compact('key', 'label', 'type');
    }
}
