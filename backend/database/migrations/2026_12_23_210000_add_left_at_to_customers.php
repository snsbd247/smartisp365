<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** কাস্টমার কবে বন্ধ (left) হয়েছে — "নতুন ও বন্ধ কাস্টমার" রিপোর্ট ও ড্যাশবোর্ডের জন্য */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->date('left_at')->nullable()->after('connection_date')->index();
        });
        // আগে বন্ধ হওয়াদের আসল তারিখ জানা নেই; শেষ পরিবর্তনের দিনটাই ধরা হলো
        DB::table('customers')->where('status', 'left')->update(['left_at' => DB::raw('DATE(updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['left_at']);
            $table->dropColumn('left_at');
        });
    }
};
