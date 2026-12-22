<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;

/** ইউজার শুধু এই জোন/এলাকার কাস্টমার দেখে (না থাকলে ব্রাঞ্চ অনুযায়ী)। */
class UserScope extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
