<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ধাপ ১৩ (ফেজ ১০ক): কর্মচারী, হাজিরা, ছুটি, অগ্রিম, বেতন (database_schema.md §১৩)
return new class extends Migration
{
    public function up(): void
    {
        foreach (['departments', 'designations'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name', 100)->unique();
                $table->timestamps();
            });
        }

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete(); // লগিন থাকলে; কমিশন ও "আমার বেতন" এখান থেকে
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->string('mobile', 20)->nullable();
            $table->text('nid_number')->nullable(); // এনক্রিপ্টেড
            $table->string('address', 255)->nullable();
            $table->string('emergency_contact', 100)->nullable();
            $table->date('join_date');
            $table->date('left_date')->nullable();
            $table->string('status', 10)->default('active'); // active / left
            $table->decimal('basic_salary', 12, 2)->default(0);
            $table->json('salary_items')->nullable(); // [{name, type: earning/deduction, calc: fixed/percent, amount}]
            $table->decimal('collection_percent', 5, 2)->default(0); // নিজের তোলা বিলের কত %
            $table->decimal('connection_bonus', 10, 2)->default(0); // প্রতি নতুন সংযোগে
            $table->text('bank_account')->nullable(); // বেতন কোথায় যাবে; এনক্রিপ্টেড
            $table->string('device_user_id', 20)->nullable()->unique(); // হাজিরা মেশিনে তার নম্বর
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'branch_id']);
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->unsignedSmallInteger('days_per_year')->default(0); // 0 = সীমা নেই
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->unsignedSmallInteger('days'); // সাপ্তাহিক ও সরকারি ছুটি বাদে
            $table->string('reason', 500)->nullable();
            $table->string('status', 10)->default('pending'); // pending / approved / rejected / cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'from_date']);
            $table->index('status');
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->dateTime('check_in')->nullable();
            $table->dateTime('check_out')->nullable();
            $table->string('status', 10); // present / late / absent / leave
            $table->string('source', 10); // device / gps / manual / leave
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->unsignedInteger('distance')->nullable(); // অফিস থেকে কত মিটার দূরে
            $table->decimal('out_lat', 10, 7)->nullable();
            $table->decimal('out_lng', 10, 7)->nullable();
            $table->foreignId('leave_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
            $table->index('date');
        });

        Schema::create('hrm_holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('employee_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->decimal('amount', 12, 2);
            $table->decimal('monthly', 12, 2); // প্রতি মাসের বেতন থেকে কত কাটবে
            $table->decimal('recovered', 12, 2)->default(0);
            $table->string('status', 10)->default('open'); // open / closed / cancelled
            $table->foreignId('money_account_id')->constrained()->restrictOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });

        Schema::create('salary_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7);
            $table->string('type', 10); // bonus / cut
            $table->decimal('amount', 12, 2);
            $table->string('note', 255);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['month', 'employee_id']);
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7)->index();
            $table->string('status', 10)->default('draft'); // draft / approved / paid / cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable(); // হিসাবের সময়ের ব্রাঞ্চ
            $table->decimal('gross', 12, 2); // বেতন + ভাতা + কমিশন + বোনাস
            $table->decimal('commission', 12, 2)->default(0);
            $table->decimal('deductions', 12, 2)->default(0); // অনুপস্থিতি, জরিমানা, অন্যান্য
            $table->decimal('advance_recovery', 12, 2)->default(0);
            $table->decimal('net', 12, 2);
            $table->json('breakdown'); // দিনের হিসাব, লাইনগুলো, কোন অগ্রিম থেকে কত
            $table->string('status', 10)->default('due'); // due / paid
            $table->foreignId('money_account_id')->nullable()->constrained()->nullOnDelete();
            $table->date('paid_on')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('pay_no')->default(0); // দেওয়া বাতিল করে আবার দিলে নতুন জার্নাল
            $table->timestamps();
            $table->unique(['payroll_run_id', 'employee_id']);
            $table->index('employee_id');
        });

        $now = now();
        DB::table('leave_types')->insert(array_map(fn ($t) => ['name' => $t[0], 'days_per_year' => $t[1], 'is_paid' => $t[2], 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            [['নৈমিত্তিক ছুটি', 10, true], ['অসুস্থতার ছুটি', 14, true], ['বিনা বেতনে ছুটি', 0, false]]));

        // অগ্রিম ও বেতনের খাত; আগের "অগ্রিম দেওয়া (ভাড়া, বেতন)" এখন শুধু ভাড়া ইত্যাদির জন্য
        DB::table('accounts')->where('code', '1450')->where('name', 'অগ্রিম দেওয়া (ভাড়া, বেতন)')->update(['name' => 'অগ্রিম দেওয়া (ভাড়া ইত্যাদি)', 'updated_at' => $now]);
        foreach ([['1460', 'কর্মচারীর অগ্রিম', 'asset', 'staff_advance'], ['2150', 'বেতন দেওয়া বাকি', 'liability', 'salary_payable']] as [$code, $name, $type, $key]) {
            while (DB::table('accounts')->where('code', $code)->exists()) { // হাতে বানানো খাতের সাথে মিলে গেলে
                $code = (string) ((int) $code + 1);
            }
            DB::table('accounts')->insert(['code' => $code, 'name' => $name, 'type' => $type, 'subtype' => 'current', 'system_key' => $key, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        foreach (['payslips', 'payroll_runs', 'salary_adjustments', 'employee_advances', 'hrm_holidays', 'attendances', 'leave_requests', 'leave_types', 'employees', 'designations', 'departments'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::table('accounts')->whereIn('system_key', ['staff_advance', 'salary_payable'])->delete();
    }
};
