<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ধাপ ১ (ফেজ ২খ): অনুমোদন, বিল মওকুফ, অস্থায়ী মেয়াদ, রিসেলারের প্যাকেজ রেট */
return new class extends Migration
{
    public function up(): void
    {
        // যেকোনো কাজ যা অন্য কেউ অনুমোদন করবে (বড় মওকুফ; পরে খরচ, ফান্ড ট্রান্সফার ...)
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30); // bill_waiver ...
            $table->string('ref_type', 30)->nullable(); // invoice ...
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2)->default(0);
            $table->json('payload')->nullable(); // অনুমোদন হলে যা করা হবে
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending'); // pending / approved / rejected / cancelled
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'type']);
            $table->index(['ref_type', 'ref_id']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('waived', 12, 2)->default(0)->after('vat'); // বিল তৈরির পরে মওকুফ করা অঙ্ক (total থেকে বাদ গেছে)
        });

        Schema::table('customer_services', function (Blueprint $table) {
            // কাস্টমারের কথায় কয়েক দিন চালু; পার হলে বিল না দিলে আবার বন্ধ। পরিশোধ হলে খালি হয়।
            $table->dateTime('temp_extend_until')->nullable()->after('suspend_reason');
        });

        Schema::create('reseller_package_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->constrained()->cascadeOnDelete();
            $table->decimal('rate', 12, 2); // প্রতি মেয়াদে রিসেলারের ব্যালেন্স থেকে এই দাম কাটবে (কমিশনের বদলে)
            $table->timestamps();
            $table->unique(['reseller_id', 'package_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_package_rates');
        Schema::table('customer_services', fn (Blueprint $table) => $table->dropColumn('temp_extend_until'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('waived'));
        Schema::dropIfExists('approval_requests');
    }
};
