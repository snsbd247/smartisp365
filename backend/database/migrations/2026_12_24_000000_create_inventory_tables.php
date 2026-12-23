<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ধাপ ৬ (ফেজ ৯ক): ইনভেন্টরি — প্রোডাক্ট, গুদাম (টেকনিশিয়ানের হাতের মালও একটা "গুদাম"), স্টক, সিরিয়াল,
 * সাপ্লায়ার ও পারচেজ, কাস্টমারের কাছে বিক্রি, কাস্টমারের ডিভাইস।
 * পরিমাণ decimal(12,2) — ক্যাবল মিটারে ভাঙা হয়। সময়ের কলাম dateTime (MariaDB এর ON UPDATE এড়াতে)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->string('name', 150);
            $table->string('sku', 50)->nullable()->unique();
            $table->string('unit', 10)->default('pcs'); // pcs / meter / box / roll
            $table->boolean('track_serial')->default(false); // ONU, রাউটার — প্রতিটার সিরিয়াল/MAC
            $table->string('device_type', 10)->nullable(); // onu / router / other — কাস্টমারের ডিভাইস হলে
            $table->decimal('purchase_price', 12, 2)->default(0); // শেষ কেনা দাম
            $table->decimal('avg_cost', 12, 2)->default(0); // গড় খরচ (লাভের হিসাবের জন্য)
            $table->decimal('sale_price', 12, 2)->default(0);
            $table->decimal('min_stock', 12, 2)->default(0); // এর নিচে নামলে অ্যালার্ট (০ = বন্ধ)
            $table->boolean('is_active')->default(true);
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('type', 12)->default('store'); // store / technician
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete(); // টেকনিশিয়ানের হাতের মাল
            $table->string('address', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'warehouse_id']);
        });

        Schema::create('inventory_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('serial', 100);
            $table->string('mac', 17)->nullable()->index();
            $table->string('status', 12)->default('in_stock'); // in_stock / installed / sold / damaged
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete(); // এখন কোথায় (গুদাম বা টেকনিশিয়ান)
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete(); // বসানো বা বিক্রি হলে
            $table->unsignedBigInteger('purchase_order_id')->nullable();
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'serial']);
            $table->index(['status', 'warehouse_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            // opening / purchase / sale / sale_cancel / issue / return / transfer / install / customer_return / damage / adjustment
            $table->string('type', 20);
            $table->decimal('quantity', 12, 2); // + এলো, − গেল
            $table->decimal('balance_after', 12, 2);
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->string('ref_type', 30)->nullable(); // purchase_order / product_sale / customer_device / transfer
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->string('batch', 36)->nullable()->index(); // একসাথে করা কাজের (যেমন ট্রান্সফারের দুই দিক) চিহ্ন
            $table->foreignId('counterpart_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('inventory_serial_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['product_id', 'id']);
            $table->index(['warehouse_id', 'id']);
            $table->index(['ref_type', 'ref_id']);
            $table->index(['type', 'created_at']);
        });

        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('mobile', 20)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('type', 12)->default('equipment'); // equipment / bandwidth / service / other
            $table->decimal('opening_balance', 12, 2)->default(0); // শুরুর পাওনা (আমরা দেব)
            $table->decimal('balance', 12, 2)->default(0); // এখন কত পাওনা (+ = আমরা দেব)
            $table->boolean('is_active')->default(true);
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_no', 30)->nullable()->unique();
            $table->foreignId('vendor_id')->constrained();
            $table->foreignId('warehouse_id')->constrained();
            $table->date('date');
            $table->string('status', 12)->default('ordered'); // ordered / partial / received / cancelled
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('received_total', 12, 2)->default(0); // যতটুকু মাল এসেছে তার দাম (সাপ্লায়ারের পাওনা এটাই)
            $table->string('vendor_bill_no', 50)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['vendor_id', 'date']);
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('received_qty', 12, 2)->default(0);
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        Schema::create('vendor_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->decimal('amount', 12, 2);
            $table->string('method', 20); // cash / bank / bkash / nagad
            $table->string('reference', 100)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('vendor_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('type', 20); // opening / purchase / payment / adjustment
            $table->string('ref_type', 30)->nullable();
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->decimal('debit', 12, 2)->default(0); // আমরা দিলাম (পাওনা কমে)
            $table->decimal('credit', 12, 2)->default(0); // মাল এলো (পাওনা বাড়ে)
            $table->decimal('balance_after', 12, 2);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['vendor_id', 'id']);
        });

        Schema::create('product_sales', function (Blueprint $table) {
            $table->id();
            $table->string('sale_no', 30)->nullable()->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('buyer_name', 100)->nullable(); // কাস্টমার না হলে
            $table->string('buyer_mobile', 20)->nullable();
            $table->foreignId('warehouse_id')->constrained();
            $table->date('date');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->decimal('paid', 12, 2)->default(0); // এখনই নগদ
            $table->decimal('due', 12, 2)->default(0); // কাস্টমারের বিলে যোগ হলো
            $table->string('method', 20)->nullable(); // নগদের মাধ্যম
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('cost_total', 12, 2)->default(0);
            $table->string('status', 12)->default('completed'); // completed / cancelled
            $table->string('note', 500)->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'id']);
            $table->index(['date', 'status']);
        });

        Schema::create('product_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('inventory_serial_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('cost_price', 12, 2)->default(0);
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        Schema::create('customer_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('inventory_serial_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ownership', 10)->default('free'); // free / rent / sold
            $table->decimal('deposit', 12, 2)->default(0); // জামানত (নেওয়া হয়েছে)
            $table->decimal('monthly_rent', 12, 2)->default(0); // ভাড়া হলে প্রতি মাসের বিলে যোগ হয়
            $table->string('status', 12)->default('installed'); // installed / returned / lost
            $table->dateTime('installed_at');
            $table->foreignId('installed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('returned_at')->nullable();
            $table->boolean('deposit_refunded')->default(false);
            $table->foreignId('product_sale_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['customer_devices', 'product_sale_items', 'product_sales', 'vendor_transactions', 'vendor_payments', 'purchase_order_items',
            'purchase_orders', 'vendors', 'stock_movements', 'inventory_serials', 'stock_balances', 'warehouses', 'products', 'product_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
