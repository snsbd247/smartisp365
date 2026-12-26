<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // রিসাইকেল বিন: Studio থেকে মোছা জিনিসের মোছার আগের অবস্থা
        Schema::create('trash_items', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30)->index();
            $table->unsignedBigInteger('model_id');
            $table->string('label', 200);
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete(); // ব্রাঞ্চের ইউজার শুধু নিজেরটা দেখে
            $table->longText('data'); // [{ type, attributes }], প্রথমটা মূল, বাকিগুলো তার সাথের; এনক্রিপ্টেড
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->index();
            $table->unique(['type', 'model_id']);
        });

        Schema::table('employees', fn (Blueprint $table) => $table->string('photo', 60)->nullable()->after('note')); // hrm/photos এ ফাইলের নাম

        $now = now();
        foreach ([
            ['bill_link', 'বিলের লিংক', 'প্রিয় {name}, আপনার ইন্টারনেট বিল {invoice}, বাকি ৳{due}। বিল দেখুন ও পরিশোধ করুন: {link} - {company}'],
            ['receipt_link', 'রসিদের লিংক', 'প্রিয় {name}, ৳{amount} পাওয়া গেছে। রসিদ {receipt}: {link} ধন্যবাদ - {company}'],
        ] as [$key, $name, $body]) {
            DB::table('sms_templates')->insertOrIgnore(['key' => $key, 'name' => $name, 'body' => $body, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('sms_templates')->whereIn('key', ['bill_link', 'receipt_link'])->delete();
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('photo'));
        Schema::dropIfExists('trash_items');
    }
};
