<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// database_schema.md §৩ — পুরোনো কাস্টমারের রেফারেলে পুরস্কার, আর নতুন সংযোগে কুপনের ছাড়
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('referral_code', 16)->nullable()->unique()->after('referrer');
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('referred_customer_id')->unique()->constrained('customers')->cascadeOnDelete();
            $table->string('code', 16);
            $table->decimal('reward_amount', 10, 2)->default(0);
            // pending = নতুন কাস্টমার এসেছে, এখনো টাকা দেয়নি; earned = পুরস্কার পাওনা; applied = বিলে ছাড় বসেছে
            $table->enum('status', ['pending', 'earned', 'applied', 'cancelled'])->default('pending')->index();
            $table->timestamp('earned_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->timestamps();
            $table->index(['referrer_customer_id', 'status']);
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->enum('type', ['fixed', 'percent']);
            $table->decimal('value', 10, 2);
            $table->unsignedInteger('max_uses')->default(0); // 0 = যতবার খুশি
            $table->unsignedInteger('used_count')->default(0);
            $table->date('starts_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active')->index();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 10, 2);
            $table->timestamp('created_at')->nullable();
            $table->unique(['coupon_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('referrals');
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('referral_code'));
    }
};
