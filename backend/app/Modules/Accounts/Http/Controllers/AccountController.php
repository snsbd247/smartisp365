<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CashCount;
use App\Modules\Accounts\Models\JournalLine;
use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Accounts\Models\Settlement;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\AccountReports;
use App\Modules\Accounts\Services\Journal;
use App\Modules\Accounts\Services\MoneyRouter;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Accounts\Support\AccountSettings;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Studio → অ্যাকাউন্টস: সারাংশ, হিসাবের খাত (Chart of Accounts), টাকার হিসাব, ক্যাশ গোনা, সেটিংস */
class AccountController extends Controller
{
    use ApiResponse;

    private const SUBTYPES = ['asset' => ['current', 'fixed'], 'liability' => ['current', 'long'], 'equity' => [], 'income' => ['operating', 'other', 'contra'], 'expense' => ['direct', 'operating']];

    private const CODES = ['asset' => 1400, 'liability' => 2500, 'equity' => 3200, 'income' => 4900, 'expense' => 6200];

    public function __construct(private Journal $journal) {}

    /** "ক্যাশ ও ব্যাংক" পেজের উপরের অংশ */
    public function summary(Request $request, AccountReports $reports): JsonResponse
    {
        $user = $request->user();
        $own = fn ($q) => $q->when($user->branch_id, fn ($w, $b) => $w->where('branch_id', $b));
        $balance = fn (string $key) => round((float) $own(JournalLine::where('account_id', $this->journal->id($key)))->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) AS b')->value('b'), 2);
        $month = $reports->build('pl', ['from' => now()->startOfMonth()->toDateString()], $user)['summary'];

        return $this->ok([
            'money' => $this->money($request), 'wallets' => $balance('wallets'),
            'receivable' => $balance('receivable'), 'dedicated_receivable' => $balance('dedicated_receivable'),
            'payable' => -$balance('payable'), 'deposits' => -$balance('deposits'), 'reseller_balance' => -$balance('reseller_balance'), 'vat_payable' => -$balance('vat_payable'),
            'month' => $month, 'pending_settlements' => $own(Settlement::where('status', 'pending'))->count(), 'pending_vouchers' => $own(Voucher::where('status', 'pending'))->count(),
            'locked_until' => AccountSettings::get('locked_until'),
        ]);
    }

    /** ফর্মে বাছার তালিকা */
    public function options(Request $request): JsonResponse
    {
        return $this->ok([
            'accounts' => Account::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name', 'type', 'subtype', 'system_key'])
                ->map(fn (Account $a) => $a->only(['id', 'code', 'name', 'type', 'subtype']) + ['selectable' => ! in_array($a->system_key, VoucherService::CONTROL, true), 'key' => $a->system_key]),
            'money' => $this->money($request, true),
            'branches' => $request->user()->branch_id ? [] : Branch::where('status', 'active')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** পেমেন্ট, বিক্রি ইত্যাদির ফর্মে "কোন হিসাবে" (ব্যালেন্স ছাড়া) */
    public function moneyOptions(Request $request): JsonResponse
    {
        return $this->ok(MoneyRouter::visible($request->user())->where('is_active', true)->orderBy('id')->get()
            ->map(fn (MoneyAccount $m) => $m->only(['id', 'name', 'type', 'methods', 'branch_id'])));
    }

    // ── হিসাবের খাত ────────────────────────────────

    public function chart(Request $request): JsonResponse
    {
        $branch = $request->user()->branch_id;
        $sums = JournalLine::query()->when($branch, fn ($q, $b) => $q->where('branch_id', $b))->groupBy('account_id')->selectRaw('account_id, SUM(debit) - SUM(credit) AS net, COUNT(*) AS n')->get()->keyBy('account_id');

        return $this->ok(Account::with('money:id,account_id')->orderBy('code')->get()->map(fn (Account $a) => $a->only(['id', 'code', 'name', 'type', 'subtype', 'system_key', 'is_active', 'note']) + [
            'money_account_id' => $a->money?->id, 'used' => isset($sums[$a->id]),
            'balance' => round((float) ($sums[$a->id]->net ?? 0) * (in_array($a->type, Account::DEBIT_TYPES, true) ? 1 : -1), 2),
        ]));
    }

    public function storeAccount(Request $request): JsonResponse
    {
        $data = $this->accountData($request);
        $data['code'] ??= $this->nextCode(self::CODES[$data['type']]);

        return $this->ok(Account::create($data), 'খাত যোগ হয়েছে', [], 201);
    }

    public function updateAccount(Request $request, Account $account): JsonResponse
    {
        if ($account->money) {
            return $this->fail('টাকার হিসাব "ক্যাশ ও ব্যাংক" পেজ থেকে বদলান', 409);
        }
        $data = $this->accountData($request, $account);
        if (($data['type'] !== $account->type) && ($account->system_key || $account->lines()->exists())) {
            throw ValidationException::withMessages(['type' => 'লেনদেন হওয়া খাতের ধরন বদলানো যায় না']);
        }
        if ($account->system_key && ! ($data['is_active'] ?? true)) {
            throw ValidationException::withMessages(['is_active' => 'এই খাতে নিজে থেকে হিসাব ওঠে, তাই বন্ধ করা যায় না']);
        }
        $account->update(array_filter($data, fn ($v, $k) => $k !== 'code' || $v !== null, ARRAY_FILTER_USE_BOTH));

        return $this->ok($account, 'খাত আপডেট হয়েছে');
    }

    public function destroyAccount(Account $account): JsonResponse
    {
        if ($account->system_key || $account->money || $account->lines()->exists() || Voucher::where('account_id', $account->id)->exists()) {
            return $this->fail('এই খাতে লেনদেন আছে বা নিজে থেকে হিসাব ওঠে, তাই মোছা যায় না। চাইলে বন্ধ করে রাখুন।', 409);
        }
        $account->delete();

        return $this->ok(null, 'খাত মুছে ফেলা হয়েছে');
    }

    // ── টাকার হিসাব ────────────────────────────────

    public function storeMoney(Request $request): JsonResponse
    {
        $data = $this->moneyData($request);
        $money = DB::transaction(function () use ($data, $request) {
            $account = Account::create(['code' => $this->nextCode(1050), 'name' => $data['name'], 'type' => 'asset', 'subtype' => 'cash']);

            return $this->saveMoney(new MoneyAccount(['account_id' => $account->id, 'is_active' => true]), $data, $request);
        });

        return $this->ok($money, 'হিসাব যোগ হয়েছে', [], 201);
    }

    public function updateMoney(Request $request, MoneyAccount $money): JsonResponse
    {
        $this->visible($request, $money);
        $data = $this->moneyData($request, $money);
        if ($money->is_active && ! ($data['is_active'] ?? true)) {
            if (($balance = $this->journal->balance($money->account_id)) != 0) {
                return $this->fail('এই হিসাবে ৳'.number_format($balance, 2).' আছে। আগে অন্য হিসাবে সরান।', 409);
            }
            if ($money->type === 'cash' && MoneyAccount::where('type', 'cash')->where('is_active', true)->count() <= 1) {
                return $this->fail('অন্তত একটা ক্যাশ হিসাব চালু থাকতে হবে', 409);
            }
        }
        DB::transaction(fn () => $this->saveMoney($money, $data, $request));

        return $this->ok($money, 'হিসাব আপডেট হয়েছে');
    }

    private function saveMoney(MoneyAccount $money, array $data, Request $request): MoneyAccount
    {
        $opening = [round((float) ($data['opening_balance'] ?? 0), 2), $data['opening_date'] ?? today()->toDateString()];
        $changed = ! $money->exists ? $opening[0] != 0 : ($opening[0] !== $money->opening_balance || ($opening[0] != 0 && $opening[1] !== $money->opening_date?->toDateString()));
        $locked = AccountSettings::get('locked_until');
        if ($changed && $locked && min($opening[1], $money->opening_date?->toDateString() ?? $opening[1]) <= $locked) {
            throw ValidationException::withMessages(['opening_date' => 'এই তারিখের হিসাব বন্ধ করা আছে']);
        }
        $money->fill(array_diff_key($data, ['opening_balance' => 1, 'opening_date' => 1]) + ['opening_balance' => $opening[0], 'opening_date' => $opening[0] != 0 ? $opening[1] : null])->save();
        $money->account->update(['name' => $money->name, 'is_active' => $money->is_active]);
        // এক ব্রাঞ্চে একটা মাধ্যম একটা হিসাবেই বাঁধা থাকে
        foreach (MoneyAccount::whereKeyNot($money->id)->where('branch_id', $money->branch_id)->get() as $other) {
            $keep = array_values(array_diff($other->methods ?? [], $money->methods ?? []));
            if ($money->is_active && count($keep) !== count($other->methods ?? [])) {
                $other->update(['methods' => $keep]);
            }
        }
        if ($changed) {
            $this->journal->replace("ma:{$money->id}:opening", 'opening', $opening[1], "শুরুর ব্যালেন্স — {$money->name}", [[$money->account_id, $opening[0]], ['opening_equity', -$opening[0]]],
                $money->branch_id, $request->user()->id);
        }

        return $money;
    }

    // ── ক্যাশ গোনা ────────────────────────────────

    public function counts(Request $request, MoneyAccount $money): JsonResponse
    {
        $this->visible($request, $money);
        $page = CashCount::with('creator:id,name')->where('money_account_id', $money->id)->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (CashCount $c) => $c->only(['id', 'system_balance', 'counted', 'difference', 'note', 'voucher_id'])
            + ['date' => $c->date->toDateString(), 'at' => $c->created_at->toIso8601String(), 'by' => $c->creator?->name])->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'balance' => $this->journal->balance($money->account_id)]);
    }

    /** দিনের শেষে গোনা টাকা মেলানো; চাইলে পার্থক্যটা হিসাবে তোলা (কম = খরচ, বেশি = আয়) */
    public function storeCount(Request $request, MoneyAccount $money, VoucherService $vouchers): JsonResponse
    {
        $this->visible($request, $money);
        $data = $request->validate(['counted' => ['required', 'numeric', 'min:0', 'max:999999999'], 'note' => ['nullable', 'string', 'max:500'], 'adjust' => ['nullable', 'boolean']]);
        $count = DB::transaction(function () use ($data, $money, $request, $vouchers) {
            $system = $this->journal->balance($money->account_id);
            $difference = round((float) $data['counted'] - $system, 2);
            $voucher = $difference != 0 && ($data['adjust'] ?? false) ? $vouchers->create($difference > 0 ? 'income' : 'expense', [
                'date' => today()->toDateString(), 'amount' => abs($difference), 'account_id' => $this->journal->id($difference > 0 ? 'other_income' : 'other_expense'),
                'money_account_id' => $money->id, 'note' => ($difference > 0 ? 'গোনার সময় বেশি পাওয়া' : 'গোনার সময় কম পাওয়া').($data['note'] ?? null ? ": {$data['note']}" : ''),
            ], $request->user()) : null;

            return CashCount::create(['money_account_id' => $money->id, 'date' => today(), 'system_balance' => $system, 'counted' => round((float) $data['counted'], 2),
                'difference' => $difference, 'voucher_id' => $voucher?->id, 'note' => $data['note'] ?? null, 'created_by' => $request->user()->id]);
        });
        AuditLogger::log('cash_counted', $money, [], $count->only(['system_balance', 'counted', 'difference']));

        return $this->ok($count, $count->difference == 0 ? 'হিসাব মিলেছে' : ($count->difference > 0 ? 'টাকা বেশি আছে' : 'টাকা কম আছে').' ৳'.number_format(abs($count->difference), 2), [], 201);
    }

    // ── সেটিংস ────────────────────────────────

    public function settings(): JsonResponse
    {
        return $this->ok(AccountSettings::all());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'expense_approval_above' => ['required', 'numeric', 'min:0', 'max:99999999'], 'wallet_scope' => ['required', 'in:staff,all'],
            'locked_until' => ['nullable', 'date_format:Y-m-d', 'before:today'], 'dedicated_auto' => ['required', 'boolean'],
            'vat_signatory' => ['nullable', 'string', 'max:100'], 'vat_signatory_title' => ['nullable', 'string', 'max:100'],
        ]);
        $old = AccountSettings::all();
        $changed = array_filter($data, fn ($value, $key) => $value != $old[$key], ARRAY_FILTER_USE_BOTH);
        Setting::withoutEvents(function () use ($changed) {
            foreach ($changed as $key => $value) {
                Setting::put(AccountSettings::GROUP, $key, $value);
            }
        });
        if ($changed) {
            AuditLogger::log('settings_updated', null, array_intersect_key($old, $changed), $changed + ['group' => AccountSettings::GROUP]);
        }

        return $this->ok(AccountSettings::all(), 'অ্যাকাউন্টস সেটিংস সংরক্ষণ হয়েছে');
    }

    // ────────────────────────────────

    private function money(Request $request, bool $activeOnly = false)
    {
        $rows = MoneyRouter::visible($request->user())->with(['branch:id,name', 'account:id,code'])->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderByDesc('is_active')->orderBy('id')->get();
        $sums = JournalLine::whereIn('account_id', $rows->pluck('account_id'))->groupBy('account_id')->selectRaw('account_id, SUM(debit) - SUM(credit) AS net')->pluck('net', 'account_id');

        return $rows->map(fn (MoneyAccount $m) => $m->only(['id', 'account_id', 'name', 'type', 'bank_name', 'account_number', 'branch_id', 'methods', 'opening_balance', 'is_active', 'note'])
            + ['opening_date' => $m->opening_date?->toDateString(), 'code' => $m->account->code, 'branch' => $m->branch?->name, 'balance' => round((float) ($sums[$m->account_id] ?? 0), 2)]);
    }

    private function accountData(Request $request, ?Account $account = null): array
    {
        $type = $request->input('type');

        return $request->validate([
            'code' => ['nullable', 'string', 'max:10', 'regex:/^[0-9A-Za-z-]+$/', Rule::unique('accounts')->ignore($account)], 'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(Account::TYPES)], 'subtype' => ['nullable', Rule::in(self::SUBTYPES[$type] ?? [])],
            'is_active' => ['sometimes', 'boolean'], 'note' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function moneyData(Request $request, ?MoneyAccount $money = null): array
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('money_accounts')->ignore($money)], 'type' => ['required', Rule::in(MoneyAccount::TYPES)],
            'bank_name' => ['nullable', 'string', 'max:100'], 'account_number' => ['nullable', 'string', 'max:50'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'], 'methods' => ['nullable', 'array'], 'methods.*' => [Rule::in(MoneyAccount::METHODS)],
            'opening_balance' => ['nullable', 'numeric', 'between:-999999999,999999999'], 'opening_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'is_active' => ['sometimes', 'boolean'], 'note' => ['nullable', 'string', 'max:255'],
        ]);
        if ($user->branch_id) { // ব্রাঞ্চের ইউজার শুধু নিজের ব্রাঞ্চের হিসাব বানায়
            $data['branch_id'] = $user->branch_id;
        }

        return $data;
    }

    private function nextCode(int $after): string
    {
        $used = Account::pluck('code')->flip();
        for ($code = $after + 10; isset($used[(string) $code]); $code++);

        return (string) $code;
    }

    private function visible(Request $request, MoneyAccount $money): void
    {
        abort_unless(MoneyRouter::visible($request->user())->whereKey($money->id)->exists(), 404);
        // সবার হিসাব ব্রাঞ্চের ইউজার দেখে, বদলাতে পারে না
        abort_if($request->isMethod('put') && $request->user()->branch_id && $money->branch_id !== $request->user()->branch_id, 403);
    }
}
