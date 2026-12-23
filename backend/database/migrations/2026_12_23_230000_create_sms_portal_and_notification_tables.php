<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** ধাপ ৪ (ফেজ ৫ক): SMS, OTP, পোর্টালের নোটিশ ও সার্ভার, ইউজারের নোটিফিকেশন */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->nullable()->unique(); // null = নিজের বানানো (বাল্কে ব্যবহারের জন্য); বাকিগুলো অটো SMS
            $table->string('name', 100);
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('sms_batches', function (Blueprint $table) {
            $table->id();
            $table->json('filters')->nullable(); // কাদের পাঠানো হয়েছে (এলাকা, প্যাকেজ, বকেয়া ...) বা নম্বরের তালিকা
            $table->text('body');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->string('status', 12)->default('queued'); // queued / sending / done / cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10)->default('sms');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('sms_batches')->nullOnDelete();
            $table->string('to', 20);
            $table->string('template_key', 40)->nullable();
            $table->text('body'); // OTP এর কোড এখানে থাকে না (*** দিয়ে ঢাকা)
            $table->unsignedTinyInteger('parts')->default(1);
            $table->string('status', 10)->default('queued'); // queued / sent / failed / test (টেস্ট মোড, আসলে যায়নি)
            $table->string('provider', 20)->nullable();
            $table->string('provider_message_id', 100)->nullable();
            $table->string('error', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
            $table->index(['customer_id', 'id']);
            $table->index(['batch_id', 'status']);
            $table->index('created_at');
        });

        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('mobile', 20);
            $table->string('purpose', 20); // login / verify
            $table->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('expires_at'); // timestamp নয়: MariaDB তে ON UPDATE বসে যায় (230100 দেখুন)
            $table->timestamp('used_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['mobile', 'purpose', 'id']);
        });

        Schema::create('portal_notices', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('body')->nullable();
            $table->string('type', 10)->default('notice'); // notice / marquee (উপরে স্ক্রল করা লেখা)
            $table->string('panel', 10)->default('portal'); // portal / reseller / both
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete(); // null = সব জায়গা
            $table->foreignId('zone_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('area_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('media_servers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('url', 255);
            $table->string('type', 20)->default('movie'); // movie / ftp / live_tv / other
            $table->string('note', 200)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Laravel এর স্ট্যান্ডার্ড — প্রতিটা ইউজারের নিজের নোটিফিকেশন (বেল)
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::table('customer_services', function (Blueprint $table) {
            $table->date('expiry_reminded_for')->nullable()->after('temp_extend_until'); // কোন মেয়াদের রিমাইন্ডার গেছে
        });

        Schema::table('ticket_categories', function (Blueprint $table) {
            $table->string('system_key', 30)->nullable()->unique()->after('id'); // package_change = পোর্টালের প্যাকেজ বদলের অনুরোধ
        });

        $now = now();
        DB::table('ticket_categories')->insert([
            'system_key' => 'package_change', 'name' => 'প্যাকেজ পরিবর্তন', 'priority' => 'low', 'sla_hours' => null,
            'is_active' => true, 'sort' => 8, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $templates = [
            ['bill_created', 'নতুন বিল', 'প্রিয় {name}, আপনার ইন্টারনেট বিল ৳{amount} তৈরি হয়েছে, শেষ তারিখ {due_date}। মোট বকেয়া ৳{due}। আইডি {code} - {company}', true],
            ['payment_received', 'পেমেন্ট পাওয়া গেছে', 'প্রিয় {name}, ৳{amount} পাওয়া গেছে (রসিদ {receipt})। বকেয়া ৳{due}, মেয়াদ {expiry} পর্যন্ত। ধন্যবাদ - {company}', true],
            ['expiry_reminder', 'মেয়াদ শেষের রিমাইন্ডার', 'প্রিয় {name}, আপনার ইন্টারনেটের মেয়াদ {expiry} তারিখে শেষ হবে। বকেয়া ৳{due}। লাইন চালু রাখতে সময়মতো বিল দিন। আইডি {code} - {company}', true],
            ['service_suspended', 'লাইন বন্ধ (বকেয়া)', 'প্রিয় {name}, বিল বকেয়া থাকায় আপনার ইন্টারনেট সংযোগ বন্ধ হয়েছে। বকেয়া ৳{due}। বিল দিলেই চালু হবে। - {company}', true],
            ['service_reactivated', 'লাইন আবার চালু', 'প্রিয় {name}, আপনার ইন্টারনেট সংযোগ আবার চালু হয়েছে, মেয়াদ {expiry} পর্যন্ত। ধন্যবাদ - {company}', true],
            ['ticket_created', 'অভিযোগ গ্রহণ', 'প্রিয় {name}, আপনার অভিযোগ গ্রহণ করা হয়েছে, টিকেট নম্বর {ticket}। দ্রুত সমাধানের চেষ্টা চলছে। - {company}', false],
            ['ticket_resolved', 'অভিযোগের সমাধান', 'প্রিয় {name}, আপনার অভিযোগ (টিকেট {ticket}) সমাধান হয়েছে। সমস্যা থাকলে জানান {hotline} - {company}', false],
            ['otp', 'যাচাই কোড (OTP)', '{company}: আপনার যাচাই কোড {otp}। ৫ মিনিট পর্যন্ত চলবে, কাউকে বলবেন না।', true],
        ];
        foreach ($templates as [$key, $name, $body, $active]) {
            DB::table('sms_templates')->insert(['key' => $key, 'name' => $name, 'body' => $body, 'is_active' => $active, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('ticket_categories')->where('system_key', 'package_change')->whereNotExists(
            fn ($q) => $q->select(DB::raw(1))->from('tickets')->whereColumn('tickets.category_id', 'ticket_categories.id')
        )->delete();
        Schema::table('ticket_categories', function (Blueprint $table) {
            $table->dropUnique(['system_key']);
            $table->dropColumn('system_key');
        });
        Schema::table('customer_services', fn (Blueprint $table) => $table->dropColumn('expiry_reminded_for'));
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('media_servers');
        Schema::dropIfExists('portal_notices');
        Schema::dropIfExists('otp_codes');
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('sms_batches');
        Schema::dropIfExists('sms_templates');
    }
};
