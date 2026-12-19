<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// database_schema.md §২ — backups, backup_restore_tests
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // database / files
            $table->boolean('is_full')->default(true); // files: false = শুধু আগেরবারের পর বদলানো ফাইল
            $table->string('trigger', 20); // scheduled / manual
            $table->string('file_name');
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->string('key_fingerprint', 12)->nullable(); // কোন encryption key দিয়ে তৈরি
            $table->string('local_path', 500)->nullable(); // config backup.path এর সাপেক্ষে
            $table->string('drive_path', 500)->nullable(); // null = এখনো Drive এ যায়নি
            $table->string('status', 20); // running / success / failed / deleted
            $table->text('error')->nullable();
            $table->text('upload_error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->dateTime('remote_deleted_at')->nullable();
            $table->dateTime('local_deleted_at')->nullable();
            $table->timestamps();
            $table->index(['type', 'status', 'started_at']);
        });

        Schema::create('backup_restore_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('backup_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20); // success / failed
            $table->unsignedInteger('duration_sec')->default(0);
            $table->unsignedInteger('tables_count')->default(0);
            $table->unsignedBigInteger('rows_checked')->default(0);
            $table->text('error')->nullable();
            $table->dateTime('tested_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_restore_tests');
        Schema::dropIfExists('backups');
    }
};
