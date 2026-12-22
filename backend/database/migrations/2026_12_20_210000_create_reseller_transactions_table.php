<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// রিসেলারের ব্যালেন্সের লেজার (database_schema.md §৩)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reseller_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_id')->constrained()->restrictOnDelete();
            $table->string('type', 20); // topup / recharge / commission / refund / adjustment
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('debit', 12, 2)->default(0); // ব্যালেন্স কমে
            $table->decimal('credit', 12, 2)->default(0); // ব্যালেন্স বাড়ে
            $table->decimal('balance_after', 12, 2);
            $table->string('method', 20)->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');
            $table->index(['reseller_id', 'id']);
            $table->index(['reseller_id', 'type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_transactions');
    }
};
