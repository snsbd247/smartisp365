<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** রাউটারের প্রতি ইন্টারফেসের RX/TX গ্রাফ: এখনকার অবস্থা + পুরোনো দিনের ইতিহাস */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('router_interfaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);                       // রাউটারে যে নাম (ether1, sfp-sfpplus1, bridge)
            $table->string('type', 30)->nullable();             // ether / bridge / vlan / pppoe-in ...
            $table->string('comment', 200)->nullable();         // রাউটারে লেখা কমেন্ট
            $table->boolean('enabled')->default(true);          // disabled নয়
            $table->boolean('running')->default(false);         // লিংক আছে
            $table->unsignedInteger('speed_mbps')->nullable();  // ইথারনেটের লিংক স্পিড
            $table->boolean('watch')->default(false);           // গ্রাফের ইতিহাস রাখা হবে কি না
            $table->unsignedBigInteger('rx_byte')->nullable();  // শেষ পড়া কাউন্টার
            $table->unsignedBigInteger('tx_byte')->nullable();
            $table->unsignedBigInteger('in_bps')->nullable();   // শেষ হিসাব করা গতি (rx = নামছে)
            $table->unsignedBigInteger('out_bps')->nullable();
            $table->dateTime('counted_at')->nullable();         // কাউন্টার শেষ কবে পড়া হয়েছে
            $table->dateTime('changed_at')->nullable();         // চালু/বন্ধ শেষ কবে বদলেছে
            $table->dateTime('seen_at')->nullable();            // রাউটারে শেষ কবে পাওয়া গেছে
            $table->unique(['router_id', 'name']);
        });

        Schema::create('router_traffic_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('router_interface_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('step');               // ধাপ সেকেন্ডে: 60 / 300 / 3600
            $table->dateTime('at');                             // ধাপের শুরু
            $table->unsignedBigInteger('in_avg');               // গড় bps
            $table->unsignedBigInteger('out_avg');
            $table->unsignedBigInteger('in_max');               // সর্বোচ্চ কত উঠেছিল
            $table->unsignedBigInteger('out_max');
            $table->unsignedBigInteger('in_min');               // সর্বনিম্ন কততে ছিল
            $table->unsignedBigInteger('out_min');
            $table->unique(['router_interface_id', 'step', 'at']);
            $table->index(['step', 'at']);                      // পুরোনো মোছার জন্য
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('router_traffic_samples');
        Schema::dropIfExists('router_interfaces');
    }
};
