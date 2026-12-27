<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Public IP ছাড়া রাউটার: সার্ভার ঢোকে না, রাউটার নিজেই কয়েক সেকেন্ড পরপর ভাউচার আনে */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routers', function (Blueprint $table) {
            $table->string('link', 10)->default('api')->after('name'); // api = সার্ভার ঢোকে, pull = রাউটার নিজে আনে
            $table->text('pull_key')->nullable()->after('password');   // encrypted; রাউটারের স্ক্রিপ্টে বসে
            $table->char('pull_hash', 64)->nullable()->unique()->after('pull_key');
            $table->json('hotspot_setup')->nullable()->after('lan_interface'); // কমান্ড ফাইলের ঘরগুলো: wan, port, network
            $table->string('host', 100)->nullable()->change();
            $table->string('username', 100)->nullable()->change();
            $table->text('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('routers', fn (Blueprint $table) => $table->dropUnique(['pull_hash']));
        Schema::table('routers', fn (Blueprint $table) => $table->dropColumn(['link', 'pull_key', 'pull_hash', 'hotspot_setup']));
    }
};
