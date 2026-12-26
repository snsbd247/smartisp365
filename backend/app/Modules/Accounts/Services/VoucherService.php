<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\JournalEntry;
use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Support\AccountSettings;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\ApprovalService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * হাতে লেখা লেনদেন: খরচ, আয়, টাকা সরানো, জার্নাল, কাস্টমারকে টাকা ফেরত।
 * সীমার বেশি খরচ ও জার্নালে অনুমোদন লাগে (accounts.approve); অনুমোদনের আগে হিসাবে ওঠে না।
 */
class VoucherService
{
    /** যেগুলোয় টাকা বেরোয় বা হিসাব বদলায়, তাই অনুমোদন লাগতে পারে */
    private const NEEDS_APPROVAL = ['expense', 'journal'];

    /** যে খাতের ব্যালেন্স অন্য লেজারের যোগফল (কাস্টমার, সাপ্লায়ার, স্টক...), তাই হাতে লেখা যায় না */
    public const CONTROL = ['wallets', 'receivable', 'dedicated_receivable', 'inventory', 'payable', 'reseller_balance', 'deposits', 'staff_advance', 'salary_payable'];

    public function __construct(private Journal $journal, private Wallets $wallets) {}

    /** $data = যাচাই করা ঘর (VoucherController) */
    public function create(string $type, array $data, User $user): Voucher
    {
        return DB::transaction(function () use ($type, $data, $user) {
            $money = isset($data['money_account_id']) ? MoneyAccount::findOrFail($data['money_account_id']) : null;
            $wallet = isset($data['wallet_user_id']) ? User::findOrFail($data['wallet_user_id']) : null;
            if ($wallet && $this->wallets->balance($wallet->id) < round((float) $data['amount'], 2)) {
                throw ValidationException::withMessages(['wallet_user_id' => "{$wallet->name} এর হাতে এত টাকা নেই"]);
            }
            $voucher = new Voucher(array_intersect_key($data, array_flip(['date', 'amount', 'account_id', 'money_account_id', 'to_money_account_id', 'wallet_user_id',
                'fee', 'lines', 'customer_id', 'payee', 'reference', 'note', 'attachment', 'attachment_name'])));
            $voucher->fill(['type' => $type, 'amount' => round((float) $data['amount'], 2), 'created_by' => $user->id,
                'branch_id' => $user->branch_id ?? $money?->branch_id ?? $wallet?->branch_id]);
            $waits = in_array($type, self::NEEDS_APPROVAL, true) && ! $user->can('accounts.approve') && $voucher->amount > (float) AccountSettings::get('expense_approval_above');
            $voucher->status = $waits ? 'pending' : 'approved';
            $voucher->save();
            $voucher->forceFill(['voucher_no' => sprintf('%s-%s-%06d', ['expense' => 'EXP', 'income' => 'INC', 'transfer' => 'TRF', 'journal' => 'JRN', 'refund' => 'RFD'][$type],
                now()->format('ym'), $voucher->id)])->saveQuietly();

            if ($waits) {
                app(ApprovalService::class)->request('voucher', $voucher->amount, $voucher->note ?: $this->title($voucher),
                    ['voucher_no' => $voucher->voucher_no, 'title' => $this->title($voucher)], $voucher, null, $voucher->branch_id);
            } else {
                $this->post($voucher);
            }

            return $voucher;
        });
    }

    /** হিসাবে তোলা */
    private function post(Voucher $v): void
    {
        if ($v->type === 'refund') { // কাস্টমারের লেজার থেকে জার্নাল হয় (AutoPoster)
            app(BillingService::class)->refundAdvance(Customer::findOrFail($v->customer_id), $v);

            return;
        }
        $from = $v->wallet_user_id ? ['wallets', ['user', $v->wallet_user_id]] : [$v->money?->account_id, null];
        $lines = match ($v->type) {
            'expense' => [[$v->account_id, $v->amount], [$from[0], -$v->amount, $from[1]]],
            'income' => [[$from[0], $v->amount, $from[1]], [$v->account_id, -$v->amount]],
            'transfer' => [[$v->toMoney->account_id, $v->amount - $v->fee], ['bank_charge', $v->fee], [$from[0], -$v->amount]],
            'journal' => array_map(fn ($l) => [(int) $l['account_id'], (float) ($l['debit'] ?? 0) - (float) ($l['credit'] ?? 0)], $v->lines),
        };
        $this->journal->post("v:{$v->id}", $v->type, $v->date, $this->title($v).($v->note ? ": {$v->note}" : ''), $lines, $v->branch_id, $v->created_by);
    }

    /** ApprovalService থেকে */
    public function approveRequest(ApprovalRequest $approval): void
    {
        $voucher = Voucher::lockForUpdate()->findOrFail($approval->ref_id);
        if ($voucher->status !== 'pending') {
            throw new ConflictHttpException('ভাউচারটি আর অপেক্ষায় নেই');
        }
        $voucher->update(['status' => 'approved', 'decided_by' => auth('web')->id(), 'decided_at' => now()]);
        $this->post($voucher);
    }

    public function closeRequest(ApprovalRequest $approval, string $status, User $user, ?string $note): void
    {
        Voucher::whereKey($approval->ref_id)->where('status', 'pending')->first()
            ?->update(['status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
    }

    /** ভুল হলে বাতিল: জার্নালে উল্টো এন্ট্রি, পুরোনো এন্ট্রি থেকে যায় */
    public function cancel(Voucher $voucher, string $reason, User $user): void
    {
        DB::transaction(function () use ($voucher, $reason, $user) {
            $voucher = Voucher::lockForUpdate()->findOrFail($voucher->id);
            if ($voucher->status !== 'approved') {
                throw new ConflictHttpException($voucher->status === 'pending' ? 'এটা অনুমোদনের অপেক্ষায় আছে — অনুমোদন পেজ থেকে ফিরিয়ে নিন' : 'ভাউচারটি আগেই বাতিল');
            }
            if ($voucher->type === 'refund') {
                throw new ConflictHttpException('কাস্টমারকে ফেরত দেওয়া টাকা বাতিল করা যায় না। টাকা আবার পেলে পেমেন্ট হিসেবে নিন।');
            }
            $this->journal->reverse("v:{$voucher->id}:cancel", "v:{$voucher->id}", Carbon::today(), "{$voucher->voucher_no} বাতিল: {$reason}", $user->id);
            $voucher->update(['status' => 'cancelled', 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $reason]);
            AuditLogger::log('voucher_cancelled', $voucher, [], ['voucher_no' => $voucher->voucher_no, 'reason' => $reason]);
        });
    }

    public function title(Voucher $v): string
    {
        return match ($v->type) {
            'transfer' => "{$v->money?->name} → {$v->toMoney?->name}",
            'journal' => 'জার্নাল',
            'refund' => 'কাস্টমারকে ফেরত',
            default => Account::whereKey($v->account_id)->value('name').($v->payee ? " — {$v->payee}" : ''),
        };
    }

    public function entry(Voucher $v): ?JournalEntry
    {
        return JournalEntry::with('lines.account')->where('source', "v:{$v->id}")->first();
    }
}
