<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// database_schema.md §১৮ — নিজের বানানো রিপোর্ট: কোন রিপোর্ট, কোন ফিল্টার, কোন কলাম ও কোন সময়কাল
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('report', 40)->index();
            // ফিল্টার (branch/zone/area/package/method/group_by/type) — তারিখ নয়
            $table->json('params')->nullable();
            // কোন কলামগুলো দেখাবে; null = সব
            $table->json('columns')->nullable();
            // this_month, last_month, last30, next7, custom (custom হলে params এ from/to)
            $table->string('period', 20)->nullable();
            $table->boolean('is_shared')->default(false);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['created_by', 'report']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_templates');
    }
};
