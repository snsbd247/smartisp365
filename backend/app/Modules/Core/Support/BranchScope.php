<?php

namespace App\Modules\Core\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * কে কোন কাস্টমারের ডাটা দেখে (architecture.md §৫):
 * রিসেলার = শুধু নিজের কাস্টমার; ব্রাঞ্চ-নির্দিষ্ট ইউজার = নিজের ব্রাঞ্চ; জোন/এলাকায় সীমিত ইউজার = সেই জোন/এলাকা; বাকিরা সব।
 * $through = যে relation এর মাধ্যমে দেখতে হবে (যেমন invoices → customer); null = এটাই customers টেবিল।
 * Console, queue ও কাস্টমার পোর্টালে কোনো web ইউজার থাকে না, তাই ফিল্টারও হয় না।
 */
class BranchScope implements Scope
{
    public function __construct(private ?string $through = null) {}

    public function apply(Builder $builder, Model $model): void
    {
        $guard = Auth::guard('web');
        if (! $guard->hasUser()) {
            return;
        }
        $user = $guard->user();
        $reseller = $user->panel() === Panel::RESELLER;
        $location = $reseller ? null : $user->locationScope();
        if (! $reseller && $user->branch_id === null && ! $location) {
            return;
        }
        if ($this->through) {
            $builder->whereHas($this->through); // customers এর নিজের BranchScope ই ফিল্টার করে

            return;
        }
        if ($reseller) {
            $builder->where($model->qualifyColumn('reseller_id'), $user->reseller?->id ?? 0);

            return;
        }
        if ($user->branch_id !== null) {
            $builder->where($model->qualifyColumn('branch_id'), $user->branch_id);
        }
        if ($location) { // জোন/এলাকায় সীমিত ইউজার (user_scopes)
            $builder->where(fn (Builder $q) => $q->whereIn($model->qualifyColumn('zone_id'), $location['zones'] ?: [0])
                ->orWhereIn($model->qualifyColumn('area_id'), $location['areas'] ?: [0]));
        }
    }
}
