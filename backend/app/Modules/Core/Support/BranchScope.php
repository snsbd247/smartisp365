<?php

namespace App\Modules\Core\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * ব্রাঞ্চ-নির্দিষ্ট ইউজার শুধু নিজের ব্রাঞ্চের ডাটা দেখে (architecture.md §৫)।
 * $through = যে relation এর branch_id দেখতে হবে (যেমন invoices → customer); null = নিজের branch_id।
 * Console, queue ও কাস্টমার পোর্টালে কোনো web ইউজার থাকে না, তাই ফিল্টারও হয় না।
 */
class BranchScope implements Scope
{
    public function __construct(private ?string $through = null) {}

    public function apply(Builder $builder, Model $model): void
    {
        $guard = Auth::guard('web');
        $branchId = $guard->hasUser() ? $guard->user()->branch_id : null;
        if ($branchId === null) {
            return;
        }
        $this->through
            ? $builder->whereHas($this->through) // ওই model এর নিজের BranchScope ই ফিল্টার করে
            : $builder->where($model->qualifyColumn('branch_id'), $branchId);
    }
}
