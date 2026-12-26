<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ধাপ ১০: BTRC লগ (database_schema.md §১৫) */
return new class extends Migration
{
    public function up(): void
    {
        // যে ডিভাইসগুলো লগ পাঠায়
        Schema::create('log_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('network_device_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->string('ip', 45)->unique(); // এই ঠিকানা থেকে আসা লগই নেওয়া হয়
            $table->boolean('is_active')->default(true);
            $table->boolean('expects_nat')->default(false); // NAT লগ আসার কথা; না এলে অ্যালার্ট
            $table->dateTime('syslog_at')->nullable();
            $table->dateTime('nat_at')->nullable();
            $table->unsignedBigInteger('syslog_count')->default(0);
            $table->unsignedBigInteger('nat_count')->default(0);
            $table->string('config_status', 10)->nullable(); // pending / done / failed
            $table->string('config_error', 300)->nullable();
            $table->dateTime('config_at')->nullable();
            $table->timestamps();
        });

        // IPv4 সংখ্যা হিসেবে: জায়গা কম লাগে, খোঁজা দ্রুত
        Schema::create('nat_logs', function (Blueprint $table) {
            $table->id();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable(); // null = শুধু শুরুর খবর এসেছে (syslog)
            $table->unsignedInteger('log_source_id');
            $table->unsignedTinyInteger('proto');
            $table->unsignedInteger('src_ip');
            $table->unsignedSmallInteger('src_port');
            $table->unsignedInteger('nat_ip');
            $table->unsignedSmallInteger('nat_port');
            $table->unsignedInteger('dst_ip');
            $table->unsignedSmallInteger('dst_port');
            $table->index(['nat_ip', 'nat_port', 'started_at']);
            $table->index(['src_ip', 'started_at']);
            $table->index('started_at');
        });

        Schema::create('syslogs', function (Blueprint $table) {
            $table->id();
            $table->dateTime('logged_at');
            $table->unsignedInteger('log_source_id');
            $table->unsignedTinyInteger('severity');
            $table->string('topics', 80)->nullable();
            $table->string('message', 1000);
            $table->index(['log_source_id', 'logged_at']);
            $table->index('logged_at');
        });

        // প্রতি কাস্টমারের নির্দিষ্ট Public IP ও পোর্ট; হিসাব করেই বের হয়, তাই প্রতি কাস্টমারের আলাদা সারি নেই
        Schema::create('nat_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->string('private_from', 15);
            $table->string('private_to', 15);
            $table->string('public_from', 15);
            $table->string('public_to', 15);
            $table->unsignedSmallInteger('port_from')->default(1024);
            $table->unsignedSmallInteger('port_to')->default(65535);
            $table->unsignedSmallInteger('ports_per_user');
            $table->string('out_interface', 60)->nullable();
            $table->dateTime('active_from')->nullable(); // রাউটারে বসানোর সময়; null = এখনো খসড়া
            $table->dateTime('active_to')->nullable();
            $table->timestamps();
        });

        // কে, কখন, কোন চিঠির জন্য কী খুঁজেছে; ফলও থাকে (এনক্রিপ্টেড)। মোছা যায় না
        Schema::create('log_lookups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10); // ip / customer
            $table->json('params');
            $table->string('reference_no', 100);
            $table->string('reason', 500);
            $table->longText('result');
            $table->unsignedInteger('matches')->default(0);
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('created_at')->index();
        });

        Schema::create('log_archives', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('type', 10); // session / nat / syslog
            $table->string('file', 200);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedBigInteger('row_count');
            $table->char('sha256', 64);
            $table->char('prev_hash', 64);
            $table->char('chain_hash', 64); // SHA-256(prev_hash|type|date|sha256)
            $table->dateTime('copied_at')->nullable();   // বাইরের ডিস্ক/NAS এ
            $table->dateTime('verified_at')->nullable();
            $table->string('problem', 200)->nullable();
            $table->dateTime('deleted_at')->nullable();  // মেয়াদ শেষে ফাইল মোছা; হিসাব থাকে
            $table->dateTime('created_at');
            $table->unique(['date', 'type']);
        });
    }

    public function down(): void
    {
        foreach (['log_archives', 'log_lookups', 'nat_plans', 'syslogs', 'nat_logs', 'log_sources'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
