<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** মূসক-৬.৩: সাধারণ কাস্টমারের বিলেও কর চালানপত্রের নম্বর (ডেডিকেটেড বিলের সাথে একই সিরিজ) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('challan_no', 20)->nullable()->after('number');
            $table->timestamp('challan_at')->nullable()->after('challan_no');
            $table->index('challan_no');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['challan_no']);
            $table->dropColumn(['challan_no', 'challan_at']);
        });
    }
};
