<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** ধাপ ১৫গ (ফেজ ৫গ): অনলাইনে WiFi কোড কিনলে কাস্টমার আইডি */
return new class extends Migration
{
    private const OLD = 'আপনার WiFi কোড: {wifi_code} ({package})। ইউজারনেম ও পাসওয়ার্ড দুটোই এই কোড। - {company}';

    private const NEW = 'আপনার WiFi কোড: {wifi_code} ({package})। পোর্টাল: আইডি {user_id}, পাসওয়ার্ড {password}। - {company}';

    public function up(): void
    {
        Schema::table('hotspot_voucher_sales', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('id')->constrained()->nullOnDelete(); // অনলাইনে কিনলে
            $table->boolean('new_customer')->default(false)->after('customer_id'); // এই কেনাতেই আইডি তৈরি হয়েছে
        });
        DB::table('sms_templates')->where('key', 'hotspot_code')->where('body', self::OLD)->update(['body' => self::NEW]);
    }

    public function down(): void
    {
        DB::table('sms_templates')->where('key', 'hotspot_code')->where('body', self::NEW)->update(['body' => self::OLD]);
        Schema::table('hotspot_voucher_sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn('new_customer');
        });
    }
};
