<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\AccountReports;
use App\Modules\Accounts\Services\MoneyRouter;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Accounts\Support\AccountSettings;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Studio → অ্যাকাউন্টস → আয় ও খরচ (টাকা সরানো আর হাতে লেখা জার্নালও এখানে) */
class VoucherController extends Controller
{
    use ApiResponse;

    public function __construct(private VoucherService $vouchers) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.type' => ['nullable', Rule::in(Voucher::TYPES)], 'filter.status' => ['nullable', Rule::in(Voucher::STATUSES)], 'filter.account_id' => ['nullable', 'integer'],
            'filter.money_account_id' => ['nullable', 'integer'], 'filter.from' => ['nullable', 'date'], 'filter.to' => ['nullable', 'date'], 'filter.search' => ['nullable', 'string', 'max:100']])['filter'] ?? [];
        $query = $this->visible($request)
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['account_id'] ?? null, fn ($q, $v) => $q->where('account_id', $v))
            ->when($f['money_account_id'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('money_account_id', $v)->orWhere('to_money_account_id', $v)))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('date', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('date', '<=', $v))
            ->when(trim($f['search'] ?? ''), function ($q, $v) {
                $like = '%'.addcslashes($v, '%_\\').'%';
                $q->where(fn ($w) => $w->where('voucher_no', 'like', $like)->orWhere('payee', 'like', $like)->orWhere('note', 'like', $like)->orWhere('reference', 'like', $like));
            });
        $total = round((float) (clone $query)->where('status', 'approved')->sum('amount'), 2);
        $page = $query->with(self::WITH)->latest('date')->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (Voucher $v) => self::row($v))->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'amount' => $total]);
    }

    public function show(Request $request, int $voucher): JsonResponse
    {
        $voucher = $this->visible($request)->with(self::WITH)->findOrFail($voucher);
        $entry = $this->vouchers->entry($voucher);
        $parties = $entry ? AccountReports::parties($entry->lines) : [];
        // অনুমোদনের আগে জার্নাল হয়নি, তাই হাতে লেখা জার্নালের লাইনগুলো ভাউচার থেকেই
        $names = $entry ? collect() : Account::whereIn('id', array_column($voucher->lines ?? [], 'account_id'))->pluck('name', 'id');
        $lines = $entry ? $entry->lines->sortByDesc('debit')->values()->map(fn ($l) => ['account' => $l->account->name, 'party' => $parties["{$l->party_type}:{$l->party_id}"] ?? null, 'debit' => $l->debit, 'credit' => $l->credit])
            : array_map(fn ($l) => ['account' => $names[$l['account_id']] ?? '', 'debit' => (float) ($l['debit'] ?? 0), 'credit' => (float) ($l['credit'] ?? 0)], $voucher->lines ?? []);

        return $this->ok(self::row($voucher) + ['lines' => $lines, 'entry_no' => $entry?->entry_no]);
    }

    public function store(Request $request): JsonResponse
    {
        $type = $request->validate(['type' => ['required', 'in:expense,income,transfer,journal']])['type'];
        $user = $request->user();
        $locked = AccountSettings::get('locked_until');
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($locked ? ["after:{$locked}"] : [])], 'reference' => ['nullable', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:500'],
        ] + match ($type) {
            'expense', 'income' => ['amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'], 'account_id' => ['required', 'integer'], 'payee' => ['nullable', 'string', 'max:150'],
                'money_account_id' => ['nullable', 'integer', Rule::requiredIf(! $request->input('wallet_user_id'))], 'wallet_user_id' => ['nullable', 'integer', Rule::prohibitedIf($type === 'income')]],
            'transfer' => ['amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'], 'money_account_id' => ['required', 'integer'], 'to_money_account_id' => ['required', 'integer', 'different:money_account_id'],
                'fee' => ['nullable', 'numeric', 'min:0', 'lt:amount']],
            'journal' => ['lines' => ['required', 'array', 'min:2', 'max:30'], 'lines.*.account_id' => ['required', 'integer'], 'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
                'lines.*.credit' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'note' => ['required', 'string', 'max:500']],
        }, ['date.after' => 'এই তারিখ পর্যন্ত হিসাব বন্ধ করা আছে', 'to_money_account_id.different' => 'দুটো আলাদা হিসাব বাছুন', 'lines.min' => 'অন্তত দুটো লাইন লাগবে']);

        MoneyRouter::check($data['money_account_id'] ?? null, $user);
        MoneyRouter::check($data['to_money_account_id'] ?? null, $user, 'to_money_account_id');
        if (! empty($data['wallet_user_id'])) {
            $data['money_account_id'] = null;
            abort_unless(($wallet = User::find($data['wallet_user_id'])) && $user->seesBranch($wallet->branch_id), 404);
        }
        if (isset($data['account_id'])) {
            $this->checkAccounts([$data['account_id']], 'account_id', false);
        }
        if ($type === 'journal') {
            $this->checkAccounts(array_column($data['lines'], 'account_id'), 'lines', true);
            $data['lines'] = array_map(fn ($l) => ['account_id' => (int) $l['account_id'], 'debit' => round((float) ($l['debit'] ?? 0), 2), 'credit' => round((float) ($l['credit'] ?? 0), 2)], $data['lines']);
            [$debit, $credit] = [round(array_sum(array_column($data['lines'], 'debit')), 2), round(array_sum(array_column($data['lines'], 'credit')), 2)];
            if ($debit !== $credit || $debit <= 0 || array_filter($data['lines'], fn ($l) => ($l['debit'] > 0) === ($l['credit'] > 0))) {
                throw ValidationException::withMessages(['lines' => 'প্রতি লাইনে ডেবিট বা ক্রেডিট একটাই হবে, আর দুই পাশের যোগফল সমান হতে হবে']);
            }
            $data['amount'] = $debit;
        }
        $voucher = $this->vouchers->create($type, $data, $user);

        return $this->ok(['id' => $voucher->id, 'voucher_no' => $voucher->voucher_no, 'status' => $voucher->status],
            $voucher->status === 'pending' ? 'অঙ্কটা সীমার বেশি, তাই অনুমোদনের জন্য পাঠানো হয়েছে' : "হিসাবে উঠেছে ({$voucher->voucher_no})", [], $voucher->status === 'pending' ? 202 : 201);
    }

    public function cancel(Request $request, int $voucher): JsonResponse
    {
        $this->vouchers->cancel($this->visible($request)->findOrFail($voucher), $request->validate(['reason' => ['required', 'string', 'max:300']])['reason'], $request->user());

        return $this->ok(null, 'ভাউচার বাতিল হয়েছে');
    }

    // ── রসিদ/বিলের ছবি ────────────────────────────────

    public function storeAttachment(Request $request, int $voucher): JsonResponse
    {
        $voucher = $this->visible($request)->findOrFail($voucher);
        $file = $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']])['file'];
        $old = $voucher->attachment;
        $voucher->update(['attachment' => $file->storeAs('vouchers', $voucher->id.'-'.Str::random(12).'.'.$file->extension(), 'local'), 'attachment_name' => mb_substr($file->getClientOriginalName(), 0, 200)]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return $this->ok(null, 'রসিদ যোগ হয়েছে');
    }

    public function attachment(Request $request, int $voucher): Response
    {
        $voucher = $this->visible($request)->findOrFail($voucher);
        abort_unless($voucher->attachment && Storage::disk('local')->exists($voucher->attachment), 404);

        return response(Storage::disk('local')->get($voucher->attachment), 200, ['Content-Type' => Storage::disk('local')->mimeType($voucher->attachment),
            'Content-Disposition' => "inline; filename*=UTF-8''".rawurlencode($voucher->attachment_name), 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    // ────────────────────────────────

    private const WITH = ['account:id,code,name,type', 'money:id,name', 'toMoney:id,name', 'walletUser:id,name', 'customer:id,code,name', 'creator:id,name', 'decider:id,name'];

    public static function row(Voucher $v): array
    {
        return $v->only(['id', 'voucher_no', 'type', 'amount', 'fee', 'payee', 'reference', 'note', 'status', 'attachment_name', 'decision_note']) + [
            'date' => $v->date->toDateString(), 'account' => $v->account?->only(['id', 'name', 'type']), 'money' => $v->money?->only(['id', 'name']), 'to_money' => $v->toMoney?->only(['id', 'name']),
            'wallet_user' => $v->walletUser?->only(['id', 'name']), 'customer' => $v->customer?->only(['id', 'code', 'name']), 'by' => $v->creator?->name, 'decided_by' => $v->decider?->name,
            'decided_at' => $v->decided_at?->toIso8601String(), 'created_at' => $v->created_at->toIso8601String(),
        ];
    }

    private function visible(Request $request)
    {
        return Voucher::query()->when($request->user()->branch_id, fn ($q, $b) => $q->where('branch_id', $b));
    }

    /** হাতে লেখা যায় এমন চালু খাত কি না; টাকার হিসাব শুধু জার্নালে */
    private function checkAccounts(array $ids, string $field, bool $cash): void
    {
        $ok = Account::whereIn('id', $ids)->where('is_active', true)->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', VoucherService::CONTROL))
            ->when(! $cash, fn ($q) => $q->where(fn ($w) => $w->whereNull('subtype')->orWhere('subtype', '!=', 'cash')))->count();
        if ($ok !== count(array_unique($ids))) {
            throw ValidationException::withMessages([$field => 'এই খাতে হাতে হিসাব লেখা যায় না। অন্য খাত বাছুন।']);
        }
    }
}
