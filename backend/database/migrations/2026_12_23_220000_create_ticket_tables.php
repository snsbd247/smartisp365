<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** ধাপ ৩ (ফেজ ৮ক): টিকেট, মন্তব্য, ছবি ও স্ট্যাটাসের ইতিহাস */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('priority', 10)->default('medium'); // এই ধরনের নতুন টিকেটের অগ্রাধিকার
            $table->unsignedSmallInteger('sla_hours')->nullable(); // null = অগ্রাধিকারের সময় (সেটিংস)
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->nullable()->unique(); // TK000123, তৈরির পর id থেকে
            // কাস্টমার থাকলে তার থেকে কপি — BranchScope (ব্রাঞ্চ, রিসেলার, জোন/এলাকা সীমা) এগুলো দিয়েই ফিল্টার করে
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('area_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reseller_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_service_id')->nullable()->constrained('customer_services')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('ticket_categories')->nullOnDelete();
            $table->string('subject', 200);
            $table->text('description')->nullable();
            $table->string('priority', 10)->default('medium'); // low / medium / high / urgent
            $table->string('status', 20)->default('open'); // open / in_progress / resolved / closed
            $table->string('source', 20)->default('phone'); // phone / office / staff / reseller / portal
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sla_due_at')->nullable();
            $table->timestamp('sla_breached_at')->nullable(); // সময় পার হয়েছে (অ্যালার্ট গেছে)
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedTinyInteger('rating')->nullable(); // ১–৫, কাস্টমারের
            $table->string('rating_note', 500)->nullable();
            $table->timestamp('rated_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'sla_due_at']);
            $table->index(['assigned_to', 'status']);
            $table->index(['customer_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('ticket_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body')->nullable(); // শুধু ছবি দিলে খালি
            $table->boolean('is_internal')->default(true); // true = শুধু অফিস; false = রিসেলার/কাস্টমারও দেখে
            $table->timestamps();
            $table->index(['ticket_id', 'id']);
        });

        Schema::create('ticket_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('comment_id')->nullable()->constrained('ticket_comments')->cascadeOnDelete(); // null = টিকেট খোলার সময়
            $table->string('name', 200);
            $table->string('path');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('ticket_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // created / status / assigned / priority / category / rated / sla_breached
            $table->string('old_value', 100)->nullable();
            $table->string('new_value', 100)->nullable();
            $table->string('note', 1000)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['ticket_id', 'id']);
        });

        // শুরুর ধরন (সেটিংস → টিকেট থেকে বদলানো যায়)
        $categories = [
            ['ইন্টারনেট নেই', 'high'],
            ['স্পিড কম', 'medium'],
            ['বারবার লাইন কেটে যায়', 'medium'],
            ['রাউটার / ONU সমস্যা', 'medium'],
            ['বিল ও পেমেন্ট', 'low'],
            ['শিফটিং / নতুন সংযোগ', 'low'],
            ['অন্যান্য', 'medium'],
        ];
        $now = now();
        foreach ($categories as $i => [$name, $priority]) {
            DB::table('ticket_categories')->insert([
                'name' => $name, 'priority' => $priority, 'sla_hours' => null, 'is_active' => true, 'sort' => $i + 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_events');
        Schema::dropIfExists('ticket_attachments');
        Schema::dropIfExists('ticket_comments');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('ticket_categories');
    }
};
