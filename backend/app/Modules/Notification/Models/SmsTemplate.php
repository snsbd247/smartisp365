<?php

namespace App\Modules\Notification\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

/** SMS টেমপ্লেট: key থাকলে অটো SMS (বিল, পেমেন্ট ...), না থাকলে নিজের বানানো (বাল্কে বাছাই করা যায়) */
class SmsTemplate extends Model
{
    use Auditable;

    /** অটো SMS এর key → কোন {চলক} বসে */
    public const KEYS = [
        'bill_created' => ['name', 'code', 'amount', 'invoice', 'due_date', 'due', 'company', 'hotline'],
        'payment_received' => ['name', 'code', 'amount', 'receipt', 'due', 'expiry', 'company', 'hotline'],
        'expiry_reminder' => ['name', 'code', 'expiry', 'days', 'due', 'package', 'company', 'hotline'],
        'service_suspended' => ['name', 'code', 'due', 'company', 'hotline'],
        'service_reactivated' => ['name', 'code', 'expiry', 'company', 'hotline'],
        'ticket_created' => ['name', 'code', 'ticket', 'company', 'hotline'],
        'ticket_resolved' => ['name', 'code', 'ticket', 'company', 'hotline'],
        'request_received' => ['name', 'request', 'company', 'hotline'],
        'visit_scheduled' => ['name', 'date', 'staff', 'work', 'company', 'hotline'],
        'bill_link' => ['name', 'code', 'invoice', 'amount', 'due', 'link', 'company', 'hotline'], // তালিকা থেকে নিজে পাঠালে (BillLink)
        'receipt_link' => ['name', 'code', 'receipt', 'amount', 'due', 'link', 'company', 'hotline'],
        'hotspot_code' => ['wifi_code', 'package', 'user_id', 'password', 'company', 'hotline'],
        'otp' => ['otp', 'company'],
    ];

    /** বাল্ক SMS এ প্রতিটা কাস্টমারের জন্য যা বসে */
    public const BULK_VARS = ['name', 'code', 'due', 'expiry', 'package', 'company', 'hotline'];

    protected $fillable = ['key', 'name', 'body', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
