<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ধাপ ৮ (ফেজ ৩): MikroTik রাউটার, অনলাইন সেশন ও ব্যবহার, IP এর ইতিহাস, IP pool, Hotspot ভাউচার */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('routers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete(); // null = সব ব্রাঞ্চ
            $table->string('name', 100);
            $table->string('host', 100);
            $table->unsignedSmallInteger('api_port')->default(8728);
            $table->boolean('use_ssl')->default(false);
            $table->string('username', 100);
            $table->text('password'); // encrypted
            $table->string('mode', 10)->default('monitor'); // monitor = শুধু দেখা, control = রাউটারে লেখাও হয়
            $table->boolean('is_active')->default(true);
            $table->string('ppp_base_profile', 100)->default('default'); // নতুন প্রোফাইলে ঠিকানা/পুল/DNS এখান থেকে
            $table->string('hotspot_server', 100)->nullable(); // null = সব
            $table->string('dhcp_server', 100)->nullable();
            $table->string('notes', 500)->nullable();
            // সর্বশেষ যা দেখা গেছে
            $table->string('status', 10)->default('unknown'); // unknown / online / offline
            $table->string('identity', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('ros_version', 50)->nullable();
            $table->string('serial', 50)->nullable();
            $table->unsignedTinyInteger('cpu_load')->nullable();
            $table->unsignedBigInteger('memory_free')->nullable();
            $table->unsignedBigInteger('memory_total')->nullable();
            $table->string('uptime', 50)->nullable();
            $table->unsignedInteger('online_count')->default(0);
            $table->unsignedSmallInteger('fail_count')->default(0);
            $table->string('last_error', 300)->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('last_checked_at')->nullable();
            $table->dateTime('usage_at')->nullable(); // কাউন্টার শেষ কবে পড়া হয়েছে
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('customer_services', function (Blueprint $table) {
            // null = রাউটারের কাজ নেই, pending / synced / failed / skipped (রাউটার শুধু দেখা মোডে)
            $table->string('sync_status', 10)->nullable()->after('last_synced_at');
            $table->string('sync_error', 300)->nullable()->after('sync_status');
            $table->json('router_state')->nullable()->after('sync_error'); // রাউটারে এখন কোন নামে আছে; নাম/রাউটার বদলালে পুরোনোটা মুছতে
            $table->boolean('is_online')->default(false)->after('router_state');
            $table->dateTime('last_online_at')->nullable()->after('is_online');
            $table->string('last_ip', 45)->nullable()->after('last_online_at');
            $table->string('last_mac', 17)->nullable()->after('last_ip');
            $table->index(['sync_status', 'router_id']);
            $table->index('is_online');
        });

        Schema::create('hotspot_voucher_sales', function (Blueprint $table) {
            $table->id();
            $table->string('sale_no', 30)->unique();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('amount', 12, 2);
            $table->string('method', 20)->default('cash'); // cash / bkash / nagad / bank / গেটওয়ের নাম
            $table->unsignedBigInteger('money_account_id')->nullable();
            $table->string('buyer_name', 100)->nullable();
            $table->string('buyer_mobile', 20)->nullable();
            $table->foreignId('gateway_transaction_id')->nullable()->unique()->constrained('payment_gateway_transactions')->nullOnDelete();
            $table->date('date');
            $table->string('note', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hotspot_voucher_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained()->restrictOnDelete();
            $table->foreignId('router_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('prefix', 10)->nullable();
            $table->decimal('price', 12, 2);
            $table->string('note', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hotspot_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('package_id')->constrained()->restrictOnDelete();
            $table->foreignId('router_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('hotspot_voucher_batches')->nullOnDelete(); // null = অনলাইনে কেনা
            $table->foreignId('sale_id')->nullable()->constrained('hotspot_voucher_sales')->nullOnDelete();
            $table->decimal('price', 12, 2);
            $table->string('status', 10)->default('unused'); // unused / sold / active / expired / disabled
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->string('mac_address', 17)->nullable();
            $table->string('sync_status', 10)->nullable();
            $table->string('sync_error', 300)->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at']);
            $table->index(['sync_status', 'router_id']);
        });

        Schema::create('network_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('hotspot_voucher_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10); // pppoe / hotspot / dhcp / static
            $table->string('name', 100); // ইউজারনেম, বা MAC/IP
            $table->string('ip', 45)->nullable();
            $table->string('mac', 17)->nullable();
            $table->string('session_key', 60); // রাউটারের সেশন আইডি
            $table->dateTime('started_at');
            $table->dateTime('last_seen_at');
            $table->dateTime('ended_at')->nullable(); // null = এখন অনলাইন
            $table->unsignedBigInteger('bytes_up')->default(0);
            $table->unsignedBigInteger('bytes_down')->default(0);
            $table->unsignedBigInteger('counter_up')->default(0); // রাউটারের শেষ কাউন্টার (পরের বার পার্থক্য বের করতে)
            $table->unsignedBigInteger('counter_down')->default(0);
            $table->index(['router_id', 'ended_at']);
            $table->index(['customer_service_id', 'started_at']);
            $table->index(['ip', 'started_at']);
            $table->index('name');
        });

        Schema::create('service_usage_daily', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_service_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedBigInteger('bytes_up')->default(0);
            $table->unsignedBigInteger('bytes_down')->default(0);
            $table->unique(['customer_service_id', 'date']);
            $table->index('date');
        });

        Schema::create('ip_pools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->string('cidr', 50);
            $table->string('type', 10); // pppoe / dhcp / static / public / nat
            $table->string('gateway', 45)->nullable();
            $table->string('notes', 300)->nullable();
            $table->timestamps();
        });

        // নির্দিষ্ট (হাতে দেওয়া) IP কার কাছে কবে থেকে কবে পর্যন্ত ছিল — BTRC এর জন্যও
        Schema::create('ip_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_service_id')->constrained()->cascadeOnDelete();
            $table->string('ip_address', 45);
            $table->string('mac_address', 17)->nullable();
            $table->string('source', 10); // static / dhcp / pppoe / hotspot
            $table->dateTime('assigned_from');
            $table->dateTime('assigned_to')->nullable(); // null = চলমান
            $table->index(['ip_address', 'assigned_from']);
        });
    }

    public function down(): void
    {
        foreach (['ip_assignments', 'ip_pools', 'service_usage_daily', 'network_sessions', 'hotspot_vouchers', 'hotspot_voucher_batches', 'hotspot_voucher_sales'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('customer_services', function (Blueprint $table) {
            $table->dropIndex(['sync_status', 'router_id']);
            $table->dropIndex(['is_online']);
            $table->dropColumn(['sync_status', 'sync_error', 'router_state', 'is_online', 'last_online_at', 'last_ip', 'last_mac']);
        });
        Schema::dropIfExists('routers');
    }
};
