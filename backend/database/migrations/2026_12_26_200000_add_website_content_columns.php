<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** ওয়েবসাইটের নতুন ডিজাইন: প্যাকেজের কার্ড, আর মেনুতে FTP/টিভি সার্ভার */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->json('features')->nullable()->after('is_public'); // ওয়েবসাইটের কার্ডে, প্রতিটা এক লাইন
            $table->boolean('is_popular')->default(false)->after('features');
            $table->boolean('show_on_home')->default(true)->after('is_popular');
        });
        Schema::table('media_servers', function (Blueprint $table) {
            $table->boolean('on_website')->default(false)->after('is_active'); // না দিলে শুধু পোর্টালে
        });

        // হোম পেজের বড় লেখা এখন website.content এ
        $old = DB::table('settings')->where('group', 'website')->where('key', 'hero_title')->first();
        $title = $old ? json_decode((string) $old->value, true) : null;
        if (is_string($title) && $title !== '' && ! DB::table('settings')->where('group', 'website')->where('key', 'content')->exists()) {
            DB::table('settings')->insert([
                'group' => 'website', 'key' => 'content', 'value' => json_encode(['bn' => ['hero' => ['title' => $title]]], JSON_UNESCAPED_UNICODE),
                'is_encrypted' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if ($old) {
            DB::table('settings')->where('id', $old->id)->delete();
            Cache::forget('settings.raw');
        }
    }

    public function down(): void
    {
        Schema::table('packages', fn (Blueprint $table) => $table->dropColumn(['features', 'is_popular', 'show_on_home']));
        Schema::table('media_servers', fn (Blueprint $table) => $table->dropColumn('on_website'));
    }
};
