<?php

namespace App\Modules\Inventory\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * ব্রাঞ্চের ইউজার শুধু নিজের ব্রাঞ্চের গুদাম (ও সেই ব্রাঞ্চের টেকনিশিয়ানের হাতের মাল) দেখেন;
 * হেড অফিসের ইউজার, console ও স্টাফ অ্যাপ (নিজের গুদাম আলাদা করে খোঁজে) এ ফিল্টার নেই।
 */
class WarehouseScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $guard = Auth::guard('web');
        if (! $guard->hasUser() || $guard->user()->branch_id === null) {
            return;
        }
        $builder->where($model->qualifyColumn('branch_id'), $guard->user()->branch_id);
    }
}
