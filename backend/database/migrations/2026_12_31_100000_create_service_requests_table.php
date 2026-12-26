<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ধাপ ১৫খ (ফেজ ৫গ): কাস্টমার পোর্টালের অনুরোধ — প্যাকেজ বদল ও লাইন সরানো */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->nullable()->unique(); // SR000123
            foreach (['branch_id', 'zone_id', 'area_id', 'reseller_id'] as $column) { // BranchScope এগুলো দিয়ে ফিল্টার করে
                $table->foreignId($column)->nullable()->constrained()->nullOnDelete();
            }
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10); // package / transfer
            $table->string('status', 20)->default('pending'); // pending / approved / completed / rejected / cancelled
            $table->string('note', 500)->nullable(); // কাস্টমারের কথা
            // প্যাকেজ বদল; দাম অনুরোধের সময়ের
            $table->foreignId('from_package_id')->nullable()->constrained('packages')->nullOnDelete();
            $table->foreignId('to_package_id')->nullable()->constrained('packages')->nullOnDelete();
            $table->decimal('old_fee', 12, 2)->nullable();
            $table->decimal('new_fee', 12, 2)->nullable();
            // লাইন সরানো: নতুন জায়গা
            $table->string('old_address', 500)->nullable();
            $table->string('new_address', 500)->nullable();
            $table->foreignId('new_zone_id')->nullable()->constrained('zones')->nullOnDelete();
            $table->foreignId('new_area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->date('preferred_date')->nullable();
            $table->decimal('charge', 12, 2)->default(0);
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('work_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reply', 500)->nullable(); // অফিসের কথা বা বাতিলের কারণ, কাস্টমার দেখে
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
            $table->index(['customer_service_id', 'type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_requests');
    }
};
