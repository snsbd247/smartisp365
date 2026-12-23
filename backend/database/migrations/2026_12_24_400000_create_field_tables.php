<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** ধাপ ১১ (ফেজ ৮খ): নতুন কানেকশনের আবেদন, ওয়ার্ক অর্ডার, লাইনের সমস্যার নোটিশ ও NOC এর গ্রাফ */
return new class extends Migration
{
    public function up(): void
    {
        $location = function (Blueprint $table) { // BranchScope এগুলো দিয়ে ফিল্টার করে
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('area_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reseller_id')->nullable()->constrained()->nullOnDelete();
        };

        Schema::create('connection_requests', function (Blueprint $table) use ($location) {
            $table->id();
            $table->string('number', 20)->nullable()->unique(); // CR000123
            $location($table);
            $table->string('name', 150);
            $table->string('mobile', 20)->index();
            $table->string('alt_mobile', 20)->nullable();
            $table->string('address', 500);
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20)->default('phone'); // website / phone / office / staff
            $table->string('status', 20)->default('new'); // new / survey / approved / installing / completed / rejected
            $table->string('note', 1000)->nullable();
            $table->json('survey')->nullable(); // সার্ভের ফল: feasible, cable_m, point, note, by, at
            $table->string('reject_reason', 500)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete(); // অনুমোদনের পর
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('closed_at')->nullable(); // শেষ বা বাতিল
            $table->timestamps();
            $table->index(['status', 'id']);
        });

        Schema::create('work_orders', function (Blueprint $table) use ($location) {
            $table->id();
            $table->string('number', 20)->nullable()->unique(); // WO000123
            $location($table);
            $table->string('type', 20); // survey / installation / repair / shifting / pickup / other
            $table->string('title', 200);
            $table->string('description', 2000)->nullable();
            $table->boolean('is_urgent')->default(false);
            $table->string('status', 20)->default('open'); // open / in_progress / completed / cancelled
            $table->foreignId('connection_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contact_name', 150)->nullable();
            $table->string('contact_mobile', 20)->nullable();
            $table->string('address', 500)->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('checkin_at')->nullable(); // কাজের জায়গায় পৌঁছানো
            $table->decimal('checkin_lat', 10, 7)->nullable();
            $table->decimal('checkin_lng', 10, 7)->nullable();
            $table->unsignedInteger('checkin_accuracy')->nullable(); // মিটার
            $table->unsignedInteger('checkin_distance')->nullable(); // কাজের ঠিকানা থেকে কত মিটার দূরে
            $table->unsignedSmallInteger('failed_visits')->default(0);
            $table->json('result')->nullable(); // সার্ভের ফল, সিগন্যাল, ক্যাবল
            $table->string('completion_note', 1000)->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('otp_verified_at')->nullable();
            $table->string('otp_skip', 200)->nullable(); // OTP ছাড়া শেষ হলে কেন
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
            $table->index(['assigned_to', 'status']);
            $table->index('completed_at');
        });

        Schema::create('work_order_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->string('name', 200);
            $table->string('path'); // এনক্রিপ্টেড ফাইল
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('field_events', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 10); // request / order
            $table->unsignedBigInteger('subject_id');
            $table->string('type', 20); // created / status / assigned / scheduled / checkin / failed / note / photo …
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('old_value', 150)->nullable();
            $table->string('new_value', 150)->nullable();
            $table->string('note', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id', 'id']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('work_order_id')->nullable()->after('ticket_id')->index();
        });

        Schema::create('outages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10)->default('fault'); // fault = হঠাৎ সমস্যা, planned = নির্ধারিত কাজ
            $table->string('title', 150);
            $table->string('message', 1000)->nullable(); // পোর্টালে দেখায়
            $table->string('scope_type', 10); // branch / zone / area / router / device / pon / map
            $table->json('scope')->nullable();
            $table->string('scope_label', 200);
            $table->dateTime('starts_at');
            $table->dateTime('expected_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->string('resolution', 500)->nullable();
            $table->unsignedInteger('affected')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('resolved_at');
        });

        Schema::create('outage_customers', function (Blueprint $table) {
            $table->foreignId('outage_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->primary(['outage_id', 'customer_id']);
            $table->index('customer_id');
        });

        Schema::create('noc_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete(); // null = সব মিলিয়ে
            $table->dateTime('at')->index();
            $table->unsignedInteger('online')->default(0);
            $table->unsignedInteger('offline')->default(0);
            $table->unsignedBigInteger('in_bps')->nullable();  // নজরে রাখা পোর্টের যোগফল
            $table->unsignedBigInteger('out_bps')->nullable();
        });

        $now = now();
        foreach ([
            ['request_received', 'কানেকশনের আবেদন গ্রহণ', 'প্রিয় {name}, আপনার নতুন কানেকশনের আবেদন পেয়েছি (নম্বর {request})। শীঘ্রই যোগাযোগ করা হবে। {hotline} - {company}', true],
            ['visit_scheduled', 'টেকনিশিয়ান যাওয়ার সময়', 'প্রিয় {name}, {date} আমাদের টেকনিশিয়ান {staff} আপনার ঠিকানায় যাবেন ({work})। {hotline} - {company}', false],
        ] as [$key, $name, $body, $active]) {
            DB::table('sms_templates')->insertOrIgnore(['key' => $key, 'name' => $name, 'body' => $body, 'is_active' => $active, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('sms_templates')->whereIn('key', ['request_received', 'visit_scheduled'])->delete();
        Schema::dropIfExists('noc_samples');
        Schema::dropIfExists('outage_customers');
        Schema::dropIfExists('outages');
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['work_order_id']);
            $table->dropColumn('work_order_id');
        });
        Schema::dropIfExists('field_events');
        Schema::dropIfExists('work_order_photos');
        Schema::dropIfExists('work_orders');
        Schema::dropIfExists('connection_requests');
    }
};
