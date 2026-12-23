<?php

namespace App\Modules\Support\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** টিকেটের ছবি/ফাইল; ডিস্কে এনক্রিপ্টেড, API দিয়ে দেখানো হয় */
class TicketAttachment extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $hidden = ['path'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(TicketComment::class, 'comment_id');
    }
}
