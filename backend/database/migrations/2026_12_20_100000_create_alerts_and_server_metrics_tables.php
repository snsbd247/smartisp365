<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// database_schema.md §২ক — alerts (সার্ভার, ব্যাকআপ, পরে রাউটার/OLT), server_metrics
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->string('key', 150); // একই সমস্যার একটাই খোলা অ্যালার্ট, যেমন server:disk:F:
            $table->string('type', 40); // disk, database, backup_failed …
            $table->string('severity', 20); // warning / critical
            $table->text('message');
            $table->string('status', 20)->default('open'); // open / acknowledged / resolved
            $table->dateTime('opened_at');
            $table->dateTime('last_seen_at');
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('acknowledged_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->dateTime('notified_at')->nullable(); // Telegram এ শেষ কখন গেছে
            $table->dateTime('resolve_notified_at')->nullable();
            $table->index(['key', 'status']);
            $table->index(['status', 'opened_at']);
        });

        Schema::create('server_metrics', function (Blueprint $table) {
            $table->id();
            $table->dateTime('checked_at')->index();
            $table->unsignedTinyInteger('cpu_percent')->nullable();
            $table->unsignedTinyInteger('memory_percent')->nullable();
            $table->json('results'); // সব চেকের ফল
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_metrics');
        Schema::dropIfExists('alerts');
    }
};
