<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('network_devices', function (Blueprint $table) {
            $table->text('cli')->nullable()->after('snmp_v3'); // { host, port, user, password, enable }; এনক্রিপ্টেড — ONU authorize/VLAN এর Telnet লগিন
            $table->json('cli_commands')->nullable()->after('cli'); // এই OLT এর জন্য বদলানো কমান্ড (authorize / deregister / vlan)
        });
    }

    public function down(): void
    {
        Schema::table('network_devices', fn (Blueprint $table) => $table->dropColumn(['cli', 'cli_commands']));
    }
};
