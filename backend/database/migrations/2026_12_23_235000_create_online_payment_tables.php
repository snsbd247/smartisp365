<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ধাপ ৫ (ফেজ ৫খ): অনলাইন পেমেন্ট (bKash, Nagad, SSLCommerz) ও পার্সোনাল bKash/Nagad ইনবক্স।
 * সময়ের কলাম dateTime — MariaDB তে প্রথম NOT NULL timestamp এ ON UPDATE বসে যায় (230100 দেখুন)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 30)->unique(); // আমাদের নম্বর: bKash merchantInvoiceNumber, Nagad orderId, SSLCommerz tran_id
            $table->string('gateway', 20); // bkash / nagad / sslcommerz / test
            $table->boolean('sandbox')->default(false); // স্যান্ডবক্সের টাকা আসল নয়
            $table->string('purpose', 20)->default('bill'); // bill (পরে hotspot ভাউচার)
            $table->string('source', 20)->default('portal'); // portal / quick_pay
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('status', 12)->default('initiated'); // initiated / success / failed / cancelled / expired
            $table->string('gateway_payment_id', 100)->nullable()->index(); // bKash paymentID, Nagad paymentRefId, SSLCommerz sessionkey
            $table->string('gateway_trx_id', 100)->nullable(); // টাকার আসল TrxID / bank_tran_id
            $table->string('payer', 40)->nullable(); // কোন নম্বর বা কার্ড থেকে
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('error', 500)->nullable();
            $table->json('meta')->nullable(); // গেটওয়ের শেষ উত্তরের দরকারি অংশ (গোপন কিছু নয়)
            $table->string('ip', 45)->nullable();
            $table->unsignedSmallInteger('checks')->default(0); // কতবার গেটওয়েতে যাচাই করা হয়েছে
            $table->dateTime('checked_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['customer_id', 'id']);
            $table->unique(['gateway', 'gateway_trx_id']); // একই TrxID দুবার নয়
        });

        Schema::create('mfs_devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('number', 20)->nullable(); // এই ফোনের পার্সোনাল bKash/Nagad নম্বর (দেখানোর জন্য)
            $table->char('token_hash', 64)->unique(); // টোকেন শুধু তৈরির সময় একবার দেখানো হয়
            $table->string('token_hint', 8);
            $table->dateTime('last_seen_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('mfs_inbox_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mfs_device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('wallet', 10)->nullable(); // bkash / nagad / rocket / upay
            $table->string('sender', 50)->nullable(); // SMS কে পাঠিয়েছে (bKash, NAGAD ...)
            $table->text('raw_text');
            $table->dateTime('received_at');
            $table->string('kind', 12)->nullable(); // received / cash_in
            $table->string('trx_id', 40)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('from_number', 20)->nullable();
            $table->string('reference', 100)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('match_by', 12)->nullable(); // reference / mobile / manual
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('new'); // new / matched / approved / rejected / duplicate / ignored
            $table->string('note', 500)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('handled_at')->nullable();
            $table->timestamps();
            $table->unique(['wallet', 'trx_id']); // একই SMS দুবার এলে একটাই থাকে
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mfs_inbox_messages');
        Schema::dropIfExists('mfs_devices');
        Schema::dropIfExists('payment_gateway_transactions');
    }
};
