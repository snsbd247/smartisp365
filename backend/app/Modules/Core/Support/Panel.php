<?php

namespace App\Modules\Core\Support;

/**
 * লগিন প্যানেল (architecture.md §৫ "লগিন প্যানেল ও URL ম্যাপ")
 * Studio/Staff/Reseller → users টেবিল (guard web), Customer → customers টেবিল (guard customer)
 */
final class Panel
{
    public const STUDIO = 'studio';
    public const STAFF = 'staff';
    public const RESELLER = 'reseller';
    public const CUSTOMER = 'customer';

    /** users টেবিলের প্যানেল */
    public const USER_PANELS = [self::STUDIO, self::STAFF, self::RESELLER];

    /** রোল → প্যানেল (database_schema.md §১) */
    public const ROLES = [
        'super_admin' => self::STUDIO,
        'admin' => self::STUDIO,
        'manager' => self::STUDIO,
        'accountant' => self::STUDIO,
        'support' => self::STUDIO,
        'log_officer' => self::STUDIO,
        'technician' => self::STAFF,
        'collector' => self::STAFF,
        'field_staff' => self::STAFF,
        'reseller' => self::RESELLER,
    ];

    public const ROLE_LABELS = [
        'super_admin' => 'সুপার এডমিন',
        'admin' => 'এডমিন',
        'manager' => 'ম্যানেজার',
        'accountant' => 'অ্যাকাউন্ট্যান্ট',
        'support' => 'সাপোর্ট',
        'log_officer' => 'লগ অফিসার',
        'technician' => 'টেকনিশিয়ান',
        'collector' => 'কালেক্টর',
        'field_staff' => 'ফিল্ড স্টাফ',
        'reseller' => 'রিসেলার',
    ];
}
