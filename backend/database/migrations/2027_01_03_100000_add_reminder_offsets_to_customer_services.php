<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** কোন মেয়াদে কোন কোন দিনের রিমাইন্ডার গেছে — "2027-01-07:7,3" */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_services', function (Blueprint $table) {
            $table->string('expiry_reminded_offsets', 60)->nullable()->after('expiry_reminded_for');
        });
    }

    public function down(): void
    {
        Schema::table('customer_services', fn (Blueprint $table) => $table->dropColumn('expiry_reminded_offsets'));
    }
};
