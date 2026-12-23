<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * otp_codes.expires_at: MariaDB (explicit_defaults_for_timestamp = OFF) টেবিলের প্রথম NOT NULL timestamp এ
 * নিজে থেকে "ON UPDATE CURRENT_TIMESTAMP" বসায়। তাই ভুল কোডে attempts বাড়লেই মেয়াদ "এখন" হয়ে যেত,
 * পরে সঠিক কোডও আর চলত না। dateTime এ এই নিয়ম নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_codes', function (Blueprint $table) {
            $table->dateTime('expires_at')->change();
        });
    }

    public function down(): void
    {
        // আগের অবস্থায় (timestamp) ফেরানো হয় না — তাতে ভুলটা আবার ফিরে আসত
    }
};
