<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** গুরুতর অ্যালার্ট অনেকক্ষণ খোলা থাকলে SMS গেছে কি না */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alerts', function (Blueprint $table) {
            $table->timestamp('escalated_at')->nullable()->after('notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('alerts', fn (Blueprint $table) => $table->dropColumn('escalated_at'));
    }
};
