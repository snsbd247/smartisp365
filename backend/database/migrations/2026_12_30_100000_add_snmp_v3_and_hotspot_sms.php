<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('network_devices', function (Blueprint $table) {
            $table->text('snmp_v3')->nullable()->after('write_community'); // { user, auth, auth_key, priv, priv_key, write }; এনক্রিপ্টেড
            $table->timestamp('last_trap_at')->nullable()->after('last_checked_at'); // ডিভাইস শেষ কবে নিজে খবর (SNMP Trap) পাঠিয়েছে
        });

        $now = now();
        DB::table('sms_templates')->insertOrIgnore(['key' => 'hotspot_code', 'name' => 'কেনা WiFi কোড', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            'body' => 'আপনার WiFi কোড: {wifi_code} ({package})। ইউজারনেম ও পাসওয়ার্ড দুটোই এই কোড। - {company}']);
    }

    public function down(): void
    {
        DB::table('sms_templates')->where('key', 'hotspot_code')->delete();
        Schema::table('network_devices', fn (Blueprint $table) => $table->dropColumn(['snmp_v3', 'last_trap_at']));
    }
};
