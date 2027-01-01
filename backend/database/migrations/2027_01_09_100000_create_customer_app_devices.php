<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** কাস্টমারের Android অ্যাপের ডিভাইস — push notification পাঠানোর Expo token (customer_devices টেবিলটা Inventory র ONU/রাউটারের) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_app_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('token')->unique(); // Expo push token
            $table->string('platform', 16)->default('android');
            $table->string('app_version', 32)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_app_devices');
    }
};
