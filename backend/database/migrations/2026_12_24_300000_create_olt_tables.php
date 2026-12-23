<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ধাপ ৯ (ফেজ ৬): OLT, switch, তাদের পোর্ট, ONU ও সিগন্যালের ইতিহাস */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('network_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete(); // null = সব ব্রাঞ্চ
            $table->string('type', 10); // olt / switch / other
            $table->string('name', 100);
            $table->string('host', 100);
            $table->unsignedSmallInteger('snmp_port')->default(161);
            $table->string('snmp_version', 5)->default('2c'); // 1 / 2c
            $table->text('community'); // encrypted
            $table->text('write_community')->nullable(); // encrypted; শুধু ONU রিবুটে লাগে
            $table->string('profile', 40)->nullable(); // OLT এর ব্র্যান্ড (OnuProfiles)
            $table->json('profile_custom')->nullable(); // এই OLT এর জন্য বদলানো SNMP ঘর
            $table->boolean('is_active')->default(true);
            $table->string('notes', 500)->nullable();
            // সর্বশেষ যা দেখা গেছে
            $table->string('status', 10)->default('unknown'); // unknown / online / offline
            $table->string('sys_name', 100)->nullable();
            $table->string('sys_descr', 300)->nullable();
            $table->unsignedBigInteger('uptime_seconds')->nullable();
            $table->unsignedInteger('onu_total')->default(0);
            $table->unsignedInteger('onu_online')->default(0);
            $table->unsignedSmallInteger('fail_count')->default(0);
            $table->string('last_error', 300)->nullable();
            $table->string('onu_error', 300)->nullable(); // ডিভাইস চালু, কিন্তু ONU পড়তে সমস্যা
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('last_checked_at')->nullable();
            $table->dateTime('ports_at')->nullable(); // পোর্টের পুরো তালিকা শেষ কবে
            $table->dateTime('onu_at')->nullable();   // ONU শেষ কবে পড়া হয়েছে
            $table->timestamps();
            $table->softDeletes();
            $table->index(['type', 'is_active']);
        });

        Schema::create('network_ports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_device_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('if_index');
            $table->string('name', 100);
            $table->string('alias', 200)->nullable();
            $table->boolean('admin_up')->default(true);
            $table->boolean('oper_up')->default(false);
            $table->unsignedInteger('speed_mbps')->nullable();
            $table->boolean('watch')->default(false); // বন্ধ হলে অ্যালার্ট
            $table->unsignedBigInteger('in_octets')->nullable();
            $table->unsignedBigInteger('out_octets')->nullable();
            $table->unsignedBigInteger('in_bps')->nullable();
            $table->unsignedBigInteger('out_bps')->nullable();
            $table->dateTime('counted_at')->nullable();
            $table->dateTime('changed_at')->nullable(); // চালু/বন্ধ শেষ কবে বদলেছে
            $table->unique(['network_device_id', 'if_index']);
        });

        Schema::create('onus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_device_id')->constrained()->cascadeOnDelete();
            $table->string('ident', 60); // সিরিয়াল বা MAC (না থাকলে SNMP index); পোর্ট বদলালেও একই ONU
            $table->string('snmp_index', 40);
            $table->string('port', 60);
            $table->unsignedInteger('onu_no')->nullable();
            $table->string('serial', 40)->nullable();
            $table->string('mac', 17)->nullable();
            $table->string('name', 150)->nullable(); // OLT তে লেখা নাম
            $table->string('model', 60)->nullable();
            $table->foreignId('customer_service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('inventory_serial_id')->nullable()->constrained()->nullOnDelete();
            $table->string('link_source', 10)->nullable(); // inventory / name / manual / none (হাতে খোলা, আর নিজে থেকে জোড়া হবে না)
            $table->string('status', 12)->default('unknown'); // online / offline / los / dying_gasp / unknown
            $table->dateTime('status_since')->nullable();
            $table->decimal('rx_power', 5, 2)->nullable();     // ONU তে পাওয়া আলো (dBm)
            $table->decimal('olt_rx_power', 5, 2)->nullable(); // এই ONU থেকে OLT তে পাওয়া আলো
            $table->decimal('tx_power', 5, 2)->nullable();
            $table->decimal('temperature', 5, 1)->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            $table->dateTime('signal_at')->nullable(); // উপরের মানগুলো কখনকার (বন্ধ হলে শেষ জানা মান থাকে)
            $table->dateTime('last_online_at')->nullable();
            $table->dateTime('logged_at')->nullable(); // ইতিহাসে শেষ লেখা
            $table->decimal('logged_rx', 5, 2)->nullable();
            $table->dateTime('removed_at')->nullable(); // OLT এর তালিকায় আর নেই
            $table->timestamps();
            $table->unique(['network_device_id', 'ident']);
            $table->index(['network_device_id', 'port']);
            $table->index(['status', 'rx_power']);
            $table->index('ident');
        });

        Schema::create('onu_signals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('onu_id')->constrained('onus')->cascadeOnDelete();
            $table->dateTime('at');
            $table->string('status', 12);
            $table->decimal('rx_power', 5, 2)->nullable();
            $table->decimal('olt_rx_power', 5, 2)->nullable();
            $table->index(['onu_id', 'at']);
            $table->index('at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onu_signals');
        Schema::dropIfExists('onus');
        Schema::dropIfExists('network_ports');
        Schema::dropIfExists('network_devices');
    }
};
