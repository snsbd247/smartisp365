<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// database_schema.md §৩, §৪ — প্যাকেজ, কানেকশন, KYC ডকুমেন্ট, বিল, পেমেন্ট, লেজার
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('connection_type', 20); // pppoe / hotspot / dhcp / static
            $table->unsignedInteger('download_kbps');
            $table->unsignedInteger('upload_kbps');
            $table->json('burst_config')->nullable();
            $table->decimal('price', 12, 2);
            $table->unsignedSmallInteger('validity')->default(1);
            $table->string('validity_unit', 10)->default('month'); // month / day / hour
            $table->unsignedInteger('data_limit_mb')->nullable();
            $table->string('mikrotik_profile', 100)->nullable();
            $table->string('radius_group', 100)->nullable();
            $table->boolean('is_public')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('customers', function (Blueprint $table) {
            // লেজারের শেষ ব্যালেন্স: + মানে বকেয়া, - মানে অগ্রিম। শুধু BillingService বদলায়।
            $table->decimal('balance', 12, 2)->default(0)->after('status')->index();
        });

        Schema::create('customer_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // nid_front / nid_back / photo / agreement / other
            $table->string('name');
            $table->string('path');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('customer_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->constrained()->restrictOnDelete();
            // routers, onus, splitter_ports টেবিল ফেজ ৩, ৬, ৭ এ; তখন FK যোগ হবে
            $table->unsignedBigInteger('router_id')->nullable()->index();
            $table->unsignedBigInteger('onu_id')->nullable()->index();
            $table->unsignedBigInteger('splitter_port_id')->nullable()->index();
            $table->string('connection_type', 20);
            $table->string('username', 100)->nullable()->unique();
            $table->text('password')->nullable(); // encrypted
            $table->string('ip_address', 45)->nullable()->index();
            $table->string('mac_address', 17)->nullable()->index();
            $table->decimal('monthly_fee', 12, 2)->nullable(); // null = প্যাকেজের দাম
            $table->decimal('discount', 12, 2)->default(0);
            $table->unsignedTinyInteger('billing_day')->nullable(); // ১–২৮; null = যেদিন থেকে শুরু
            $table->dateTime('expiry_at')->nullable(); // null = মেয়াদ নেই (ফ্রি)
            $table->unsignedTinyInteger('grace_days')->default(0);
            $table->string('status', 20)->default('active'); // active / suspended / disabled
            $table->string('suspend_reason', 50)->nullable(); // due / manual
            $table->dateTime('last_synced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'expiry_at']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_service_id')->nullable()->constrained()->nullOnDelete();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable(); // এই দিনসহ
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('vat', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->decimal('paid', 12, 2)->default(0);
            $table->decimal('due', 12, 2);
            $table->string('status', 20)->default('unpaid'); // unpaid / partial / paid / cancelled
            $table->date('due_date');
            $table->string('generated_by', 10)->default('auto'); // auto / manual
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('previous_expiry_at')->nullable(); // পেমেন্ট বাতিল হলে মেয়াদ ফেরানোর জন্য
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'status']);
            $table->index(['status', 'due_date']);
            $table->index(['customer_service_id', 'period_start']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('qty', 10, 2)->default(1);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('amount', 12, 2);
            $table->string('item_type', 20); // monthly / prorated / otc / previous_due / other
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_no', 40)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->decimal('unallocated', 12, 2)->default(0); // এখনো কোনো বিলে বসেনি (অগ্রিম)
            $table->string('method', 20); // cash / bkash / nagad / sslcommerz / bank / reseller_balance
            $table->string('reference', 100)->nullable(); // TrxID, চেক নম্বর
            $table->unsignedBigInteger('gateway_transaction_id')->nullable();
            $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('verified'); // verified / void (gateway: pending / failed)
            $table->dateTime('paid_at');
            $table->string('note', 500)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'paid_at']);
            $table->index(['collected_by', 'paid_at']);
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
        });

        Schema::create('customer_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('type', 20); // invoice / payment / adjustment / refund
            $table->string('ref_type', 20); // invoice / payment
            $table->unsignedBigInteger('ref_id');
            $table->decimal('debit', 12, 2)->default(0);
            $table->decimal('credit', 12, 2)->default(0);
            $table->decimal('balance_after', 12, 2);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');
            $table->index(['customer_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['customer_transactions', 'payment_allocations', 'payments', 'invoice_items', 'invoices', 'customer_services', 'customer_documents'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('balance'));
        Schema::dropIfExists('packages');
    }
};
