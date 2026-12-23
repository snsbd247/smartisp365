<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Accounts\Support\AccountSettings;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Panel;
use Illuminate\Validation\ValidationException;
use LogicException;

/** কোন টাকা কোন হিসাবে যাবে: হাতে বাছা হিসাব → স্টাফের হাতের নগদ → মাধ্যম অনুযায়ী (আগে নিজের ব্রাঞ্চের, তারপর সবার) */
class MoneyRouter
{
    /** মাধ্যম অনুযায়ী হিসাব; বাঁধা না থাকলে ক্যাশে */
    public function forMethod(string $method, ?int $branchId = null): MoneyAccount
    {
        $all = MoneyAccount::where('is_active', true)->orderBy('id')->get();
        $pick = fn ($rows) => $rows->firstWhere('branch_id', $branchId) ?? $rows->firstWhere('branch_id', null) ?? $rows->first();

        return $pick($all->filter(fn (MoneyAccount $m) => in_array($method, $m->methods ?? [], true)))
            ?? $pick($all->where('type', 'cash')) ?? $all->first() ?? throw new LogicException('কোনো টাকার হিসাব চালু নেই');
    }

    /** @return array{0: int|string, 1: ?array{0: string, 1: int}} [খাত, পক্ষ] */
    public function received(string $method, ?int $userId, ?int $branchId, ?int $moneyAccountId = null): array
    {
        if ($moneyAccountId && $account = MoneyAccount::find($moneyAccountId)) {
            return [$account->account_id, null];
        }
        if ($method === 'cash' && $userId && self::usesWallet(User::withTrashed()->find($userId))) {
            return ['wallets', ['user', $userId]];
        }

        return [$this->forMethod($method, $branchId)->account_id, null];
    }

    /** এই ইউজারের নেওয়া নগদ তার নিজের হাতে থাকে (অফিসে জমা দিতে হয়) */
    public static function usesWallet(?User $user): bool
    {
        return $user && ($user->panel() === Panel::STAFF || (AccountSettings::get('wallet_scope') === 'all' && $user->panel() === Panel::STUDIO));
    }

    /** ফর্মে বাছা হিসাব যাচাই: চালু ও ইউজারের দেখার মধ্যে */
    public static function check(?int $id, ?User $user, string $field = 'money_account_id'): ?MoneyAccount
    {
        if (! $id) {
            return null;
        }

        return self::visible($user)->where('is_active', true)->find($id) ?? throw ValidationException::withMessages([$field => 'টাকার হিসাব পাওয়া যায়নি']);
    }

    /** ব্রাঞ্চের ইউজার দেখে নিজের ব্রাঞ্চের ও ব্রাঞ্চ ছাড়া (সবার) হিসাব */
    public static function visible(?User $user)
    {
        return MoneyAccount::query()->when($user?->branch_id, fn ($q, $b) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $b)));
    }
}
