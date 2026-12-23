<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Models\JournalLine;
use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Accounts\Models\Settlement;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Notification\Services\Notify;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * স্টাফের হাতের নগদ: কালেকশনের টাকা যত দিন অফিসে জমা না হয় তত দিন তার নামে।
 * আলাদা টেবিল নেই; "স্টাফের হাতে নগদ" খাতের জার্নাল লাইনের party = user থেকেই ব্যালেন্স ও স্টেটমেন্ট।
 */
class Wallets
{
    public function __construct(private Journal $journal) {}

    public function balance(int $userId): float
    {
        return round((float) $this->lines($userId)->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) AS b')->value('b'), 2);
    }

    /** @return array<int, float> user_id → হাতে কত */
    public function balances(): array
    {
        return $this->all()->groupBy('party_id')
            ->selectRaw('party_id, SUM(debit) - SUM(credit) AS b')->pluck('b', 'party_id')->map(fn ($b) => round((float) $b, 2))->all();
    }

    /** সবার হাতের টাকার জার্নাল লাইন */
    public function all(): Builder
    {
        return JournalLine::where('party_type', 'user')->where('account_id', $this->journal->id('wallets'));
    }

    public function lines(int $userId): Builder
    {
        return $this->all()->where('party_id', $userId);
    }

    public function pending(int $userId): float
    {
        return round((float) Settlement::where('user_id', $userId)->where('status', 'pending')->sum('amount'), 2);
    }

    /** স্টাফ অ্যাপ থেকে: জমা দিলাম (অফিস গ্রহণ করলে হিসাবে ওঠে) */
    public function request(User $user, float $amount, ?string $note): Settlement
    {
        return DB::transaction(function () use ($user, $amount, $note) {
            User::lockForUpdate()->findOrFail($user->id);
            $free = round($this->balance($user->id) - $this->pending($user->id), 2);
            if (round($amount, 2) > $free) {
                throw new ConflictHttpException($free > 0 ? 'হাতে আছে ৳'.number_format($free, 2).', এর বেশি জমা দেওয়া যায় না' : 'জমা দেওয়ার মতো টাকা হাতে নেই');
            }
            $settlement = $this->create($user, $amount, $note, $user->id);
            $approvers = User::query()->where(fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', 'super_admin'))
                ->orWhereHas('roles.permissions', fn ($p) => $p->where('name', 'accounts.manage'))->orWhereHas('permissions', fn ($p) => $p->where('name', 'accounts.manage')))
                ->get()->filter(fn (User $u) => $u->seesBranch($user->branch_id));
            Notify::users($approvers, 'settlement_requested', "{$user->name} ৳{$settlement->amount} জমা দিচ্ছেন", $note, '/studio/accounts/wallets');

            return $settlement;
        });
    }

    /** অফিস সরাসরি বুঝে নিলে */
    public function receive(User $user, float $amount, MoneyAccount $account, ?string $note, User $by): Settlement
    {
        return DB::transaction(function () use ($user, $amount, $account, $note, $by) {
            User::lockForUpdate()->findOrFail($user->id);

            return $this->approve($this->create($user, $amount, $note, $by->id), $account, $amount, $by, null, false);
        });
    }

    /** $amount = গুনে যত পাওয়া গেছে (চাওয়ার চেয়ে কম-বেশি হতে পারে, বাকিটা হাতেই থাকে) */
    public function approve(Settlement $settlement, MoneyAccount $account, float $amount, User $by, ?string $note, bool $notify = true): Settlement
    {
        return DB::transaction(function () use ($settlement, $account, $amount, $by, $note, $notify) {
            $settlement = $this->lockPending($settlement);
            $amount = round($amount, 2);
            $balance = $this->balance($settlement->user_id);
            if ($amount > $balance) {
                throw new ConflictHttpException("{$settlement->user->name} এর হাতে আছে ৳".number_format($balance, 2).', এর বেশি জমা নেওয়া যায় না');
            }
            $settlement->update(['status' => 'approved', 'amount' => $amount, 'money_account_id' => $account->id, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
            $this->journal->post("set:{$settlement->id}", 'settlement', $settlement->date, "{$settlement->user->name} এর জমা {$settlement->settlement_no}",
                [[$account->account_id, $amount], ['wallets', -$amount, ['user', $settlement->user_id]]], $settlement->branch_id, $by->id);
            AuditLogger::log('settlement_approved', $settlement, [], ['user' => $settlement->user->name, 'amount' => $amount]);
            if ($notify) {
                Notify::user($settlement->user, 'settlement_approved', "অফিসে জমা গ্রহণ হয়েছে (৳{$amount})", $note, '/staff/collection');
            }

            return $settlement;
        });
    }

    public function reject(Settlement $settlement, User $by, string $reason): void
    {
        DB::transaction(function () use ($settlement, $by, $reason) {
            $settlement = $this->lockPending($settlement);
            $settlement->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $reason]);
            Notify::user($settlement->user, 'settlement_rejected', "অফিসে জমা গ্রহণ হয়নি (৳{$settlement->amount})", $reason, '/staff/collection');
        });
    }

    /** স্টাফ নিজে ফিরিয়ে নিলে */
    public function cancel(Settlement $settlement): void
    {
        DB::transaction(fn () => $this->lockPending($settlement)->update(['status' => 'cancelled', 'decided_at' => now()]));
    }

    private function lockPending(Settlement $settlement): Settlement
    {
        $settlement = Settlement::with('user')->lockForUpdate()->findOrFail($settlement->id);
        if ($settlement->status !== 'pending') {
            throw new ConflictHttpException('এই জমায় আগেই সিদ্ধান্ত হয়েছে');
        }

        return $settlement;
    }

    private function create(User $user, float $amount, ?string $note, int $by): Settlement
    {
        $settlement = Settlement::create(['user_id' => $user->id, 'date' => today(), 'amount' => round($amount, 2), 'note' => $note, 'status' => 'pending',
            'branch_id' => $user->branch_id, 'created_by' => $by]);
        $settlement->forceFill(['settlement_no' => sprintf('SET-%s-%06d', now()->format('ym'), $settlement->id)])->saveQuietly();

        return $settlement;
    }
}
