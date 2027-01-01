<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ধাপ ৪ক: মূসক-৬.১ (ক্রয় হিসাব পুস্তক) এর জন্য ক্রয়ে ভ্যাটের তথ্য।
 * সরবরাহকারীর BIN, ক্রয়ে দেওয়া ভ্যাট (রেয়াতযোগ্য) ও সরবরাহকারীর চালান নম্বর।
 * ভেন্ডর বিল ও পারচেজ অর্ডারের মোট টাকা ভ্যাটসহ ধরা হয়, vat_amount তার ভেতরের অংশ।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->string('bin', 30)->nullable()->after('mobile'); // সরবরাহকারীর VAT নিবন্ধন
        });

        Schema::table('vendor_bills', function (Blueprint $table) {
            $table->decimal('vat_amount', 14, 2)->default(0)->after('amount'); // amount এর ভেতরের ভ্যাট
            $table->string('supplier_challan_no', 40)->nullable()->after('bill_no'); // সরবরাহকারীর মূসক-৬.৩ চালান
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->decimal('vat_amount', 14, 2)->default(0)->after('received_total');
            $table->string('supplier_challan_no', 40)->nullable()->after('vendor_bill_no');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn(['vat_amount', 'supplier_challan_no']);
        });

        Schema::table('vendor_bills', function (Blueprint $table) {
            $table->dropColumn(['vat_amount', 'supplier_challan_no']);
        });

        Schema::table('vendors', function (Blueprint $table) {
            $table->dropColumn('bin');
        });
    }
};
