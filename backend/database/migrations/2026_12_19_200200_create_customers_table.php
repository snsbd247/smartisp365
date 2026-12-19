<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// database_schema.md §৩ — customers (লগিন: guard `customer`, পাসওয়ার্ড `portal_password`)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('area_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reseller_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('father_name', 150)->nullable();
            $table->string('mobile', 20)->index();
            $table->string('alt_mobile', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('nid_number')->nullable(); // encrypted
            $table->char('nid_hash', 64)->nullable()->index();
            $table->date('dob')->nullable();
            $table->text('address')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('kyc_status', 20)->default('pending');
            $table->timestamp('mobile_verified_at')->nullable();
            $table->string('status', 20)->default('pending'); // active / suspended / left / free / pending
            $table->date('connection_date')->nullable();
            $table->string('referrer', 150)->nullable();
            $table->string('portal_password')->nullable();
            $table->boolean('portal_enabled')->default(true);
            $table->timestamp('portal_last_login_at')->nullable();
            $table->rememberToken();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
