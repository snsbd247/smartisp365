<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ধাপ ১২ (ফেজ ৭): ম্যাপের পয়েন্ট, ফাইবার ক্যাবল, কোর, স্প্লিটার ও জোড়া (database_schema.md §৮) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('map_nodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // pop / olt / joint_box / splitter / pole / other
            $table->string('name', 100);
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->string('address', 300)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('network_device_id')->nullable()->constrained()->nullOnDelete(); // OLT হলে
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('fiber_cables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('core_count');
            $table->foreignId('from_node_id')->constrained('map_nodes');
            $table->foreignId('to_node_id')->constrained('map_nodes');
            $table->json('path')->nullable(); // মাঝের বাঁকগুলো [[lat, lng], …]; দুই মাথা node থেকে আসে
            $table->unsignedInteger('length_m')->nullable(); // হাতে লেখা দৈর্ঘ্য; ফাঁকা = ম্যাপ থেকে
            $table->string('status', 10)->default('active'); // active / cut / planned
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('fiber_cores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiber_cable_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 10)->default('ok'); // ok / reserved / broken
            $table->string('note', 200)->nullable();
            $table->unique(['fiber_cable_id', 'number']);
        });

        Schema::create('splitters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('map_node_id')->constrained();
            $table->string('name', 100);
            $table->unsignedTinyInteger('ratio'); // 2 / 4 / 8 / 16 / 32 / 64
            $table->string('notes', 300)->nullable();
            $table->timestamps();
        });

        // এক জোড়া = দুই মাথা (splice_ends)। মাথার key: core:ID, pon:PORT, sin:SPLITTER, sout:SPLITTER:PORT, svc:SERVICE
        Schema::create('splices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('map_node_id')->constrained();
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('splice_ends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('splice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('map_node_id')->constrained();
            $table->string('end_key', 60);
            $table->unique(['map_node_id', 'end_key']); // একই মাথা এক জায়গায় দুইবার জোড়া যায় না
            $table->index('end_key');
        });
    }

    public function down(): void
    {
        foreach (['splice_ends', 'splices', 'splitters', 'fiber_cores', 'fiber_cables', 'map_nodes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
