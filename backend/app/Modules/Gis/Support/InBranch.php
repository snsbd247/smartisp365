<?php

namespace App\Modules\Gis\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/** ব্রাঞ্চের ইউজার দেখে নিজের ব্রাঞ্চের ও ব্রাঞ্চ ছাড়া জিনিস (রাউটার ও OLT এর একই নিয়ম) */
trait InBranch
{
    public static function bootInBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $query) {
            $user = Auth::guard('web')->hasUser() ? Auth::guard('web')->user() : null;
            if ($user?->branch_id) {
                $column = $query->getModel()->qualifyColumn('branch_id');
                $query->where(fn ($q) => $q->whereNull($column)->orWhere($column, $user->branch_id));
            }
        });
    }
}
