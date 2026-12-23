<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** ধাপ ৭ (ফেজ ৯খ): অ্যাকাউন্টস — database_schema.md §১১ */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 100);
            $table->string('type', 10); // asset / liability / equity / income / expense
            $table->string('subtype', 12)->nullable(); // রিপোর্টের ভাগ: cash/current/fixed, current/long, operating/other/contra, direct/operating
            $table->string('system_key', 30)->nullable()->unique(); // অটো জার্নাল যেটা খোঁজে; থাকলে মোছা যায় না
            $table->boolean('is_active')->default(true);
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->index(['type', 'code']);
        });

        Schema::create('money_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->unique()->constrained();
            $table->string('name', 100);
            $table->string('type', 10); // cash / bank / mobile / gateway
            $table->string('bank_name', 100)->nullable();
            $table->string('account_number', 50)->nullable();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->json('methods')->nullable(); // এই মাধ্যমের টাকা নিজে থেকে এখানে জমা হয়
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->date('opening_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('entry_no', 30)->nullable()->unique();
            $table->date('date');
            $table->string('source', 100)->unique(); // কোথা থেকে এলো (একই কাজের দুটো এন্ট্রি হয় না)
            $table->string('type', 20); // invoice / payment / purchase / stock / voucher ...
            $table->string('narration', 255)->nullable();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['date', 'id']);
            $table->index(['type', 'date']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained();
            $table->date('date'); // রিপোর্ট দ্রুত করতে এন্ট্রি থেকে কপি
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->string('party_type', 12)->nullable(); // user / customer / reseller / vendor / dedicated
            $table->unsignedBigInteger('party_id')->nullable();
            $table->index(['account_id', 'date']);
            $table->index(['party_type', 'party_id', 'account_id']);
            $table->index('date');
        });

        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_no', 30)->nullable()->unique();
            $table->string('type', 10); // expense / income / transfer / journal / refund
            $table->date('date');
            $table->decimal('amount', 14, 2);
            $table->foreignId('account_id')->nullable()->constrained(); // খাত (expense/income)
            $table->foreignId('money_account_id')->nullable()->constrained(); // কোথা থেকে / কোথায়
            $table->foreignId('to_money_account_id')->nullable()->constrained('money_accounts'); // transfer
            $table->foreignId('wallet_user_id')->nullable()->constrained('users')->nullOnDelete(); // স্টাফের হাতের নগদ থেকে খরচ
            $table->decimal('fee', 12, 2)->default(0); // transfer এ ব্যাংক/গেটওয়ের চার্জ
            $table->json('lines')->nullable(); // journal: [{account_id, debit, credit}]
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete(); // refund
            $table->string('payee', 150)->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('note', 500)->nullable();
            $table->string('attachment')->nullable();
            $table->string('attachment_name')->nullable();
            $table->string('status', 10)->default('approved'); // pending / approved / rejected / cancelled
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable(); // বাতিল বা প্রত্যাখ্যানের কারণ
            $table->timestamps();
            $table->index(['type', 'date']);
            $table->index(['status', 'date']);
        });

        Schema::create('settlements', function (Blueprint $table) {
            $table->id();
            $table->string('settlement_no', 30)->nullable()->unique();
            $table->foreignId('user_id')->constrained(); // যার হাতের টাকা
            $table->date('date');
            $table->decimal('amount', 14, 2);
            $table->foreignId('money_account_id')->nullable()->constrained(); // কোথায় জমা হলো
            $table->string('status', 10)->default('pending'); // pending / approved / rejected / cancelled
            $table->string('note', 500)->nullable();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['status', 'date']);
        });

        Schema::create('cash_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('money_account_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('system_balance', 14, 2);
            $table->decimal('counted', 14, 2);
            $table->decimal('difference', 14, 2); // + বেশি, − কম
            $table->foreignId('voucher_id')->nullable()->constrained()->nullOnDelete(); // পার্থক্য হিসাবে তোলা হলে
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['money_account_id', 'date']);
        });

        Schema::create('vendor_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained();
            $table->foreignId('account_id')->constrained(); // কোন খরচ (ডিফল্ট ব্যান্ডউইথ)
            $table->string('bill_no', 50)->nullable();
            $table->date('date');
            $table->date('month')->nullable(); // কোন মাসের বিল
            $table->decimal('amount', 14, 2);
            $table->string('note', 500)->nullable();
            $table->string('status', 10)->default('active'); // active / cancelled
            $table->string('cancel_reason', 500)->nullable();
            $table->boolean('is_auto')->default(false); // প্রতি মাসে নিজে তৈরি
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['vendor_id', 'date']);
        });

        Schema::create('dedicated_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('contact_person', 100)->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('email', 100)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('bin', 30)->nullable(); // VAT নিবন্ধন (মূসক-৬.৩ এ লাগে)
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('vat_rate', 5, 2)->default(5);
            $table->boolean('vat_included')->default(false); // রেটের ভেতরে VAT আছে
            $table->decimal('ait_rate', 5, 2)->default(0); // ক্লায়েন্ট উৎসে কর কাটলে
            $table->unsignedSmallInteger('due_days')->default(15);
            $table->string('status', 10)->default('active'); // active / closed
            $table->decimal('balance', 14, 2)->default(0); // + = আমরা পাব
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('dedicated_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dedicated_client_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->decimal('mbps', 10, 2)->nullable(); // null = নির্দিষ্ট মাসিক টাকা (যেমন Public IP, কোলোকেশন)
            $table->decimal('rate', 12, 2); // প্রতি Mbps, অথবা মাসিক টাকা
            $table->date('start_date');
            $table->date('end_date')->nullable(); // এই দিনসহ
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('dedicated_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique();
            $table->foreignId('dedicated_client_id')->constrained();
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('subtotal', 14, 2); // VAT ছাড়া
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->decimal('vat', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->decimal('paid', 14, 2)->default(0); // উৎসে কাটা করসহ
            $table->decimal('due', 14, 2);
            $table->string('status', 10)->default('unpaid'); // unpaid / partial / paid / cancelled
            $table->date('issue_date');
            $table->date('due_date');
            $table->string('challan_no', 30)->nullable()->unique(); // মূসক-৬.৩
            $table->dateTime('challan_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->string('generated_by', 10)->default('manual'); // auto / manual
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['dedicated_client_id', 'period_start']);
            $table->index(['status', 'due_date']);
        });

        Schema::create('dedicated_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dedicated_invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('dedicated_link_id')->nullable();
            $table->string('description', 255);
            $table->decimal('mbps', 10, 2)->nullable();
            $table->decimal('rate', 12, 2);
            $table->unsignedSmallInteger('days')->nullable(); // মাসের কত দিন (পুরো মাস হলে null)
            $table->decimal('amount', 14, 2); // VAT ছাড়া
        });

        Schema::create('dedicated_payments', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_no', 30)->nullable()->unique();
            $table->foreignId('dedicated_client_id')->constrained();
            $table->date('date');
            $table->decimal('amount', 14, 2); // হাতে এসেছে
            $table->decimal('ait', 14, 2)->default(0); // উৎসে কেটে রেখেছে
            $table->string('method', 20);
            $table->foreignId('money_account_id')->nullable()->constrained();
            $table->string('reference', 100)->nullable();
            $table->string('note', 500)->nullable();
            $table->string('status', 10)->default('valid'); // valid / void
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['dedicated_client_id', 'date']);
        });

        // আগের টেবিলে: টাকা কোন হিসাবে গেল (null = মাধ্যম দেখে নিজে বাছা হয়)
        Schema::table('payments', fn (Blueprint $table) => $table->unsignedBigInteger('money_account_id')->nullable()->after('gateway_transaction_id'));
        Schema::table('reseller_transactions', fn (Blueprint $table) => $table->unsignedBigInteger('money_account_id')->nullable()->after('reference'));
        Schema::table('product_sales', function (Blueprint $table) {
            $table->unsignedBigInteger('money_account_id')->nullable()->after('method');
            $table->dateTime('cancelled_at')->nullable()->after('cancel_reason');
        });
        Schema::table('vendor_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('money_account_id')->nullable()->after('method');
            $table->string('status', 10)->default('valid')->after('note'); // valid / void
            $table->string('void_reason', 500)->nullable()->after('status');
        });
        Schema::table('vendors', function (Blueprint $table) {
            $table->decimal('monthly_bill', 14, 2)->default(0)->after('balance'); // > 0 হলে প্রতি মাসে নিজে বিল (Upstream)
            $table->unsignedBigInteger('monthly_account_id')->nullable()->after('monthly_bill');
        });
        Schema::table('customer_devices', function (Blueprint $table) {
            $table->string('deposit_source', 10)->nullable()->after('deposit'); // cash = হাতে নগদ, bill = বিলে, old = আগে থেকে জমা
            $table->string('refund_to', 10)->nullable()->after('deposit_refunded'); // cash / balance (বকেয়ায় সমন্বয়) / forfeit (কেটে রাখা)
            $table->unsignedBigInteger('refund_account_id')->nullable()->after('refund_to');
        });

        $this->seed();
    }

    /** শুরুর Chart of Accounts ও টাকার হিসাব */
    private function seed(): void
    {
        $now = now();
        $chart = [
            ['1190', 'স্টাফের হাতে নগদ', 'asset', 'cash', 'wallets'],
            ['1200', 'কাস্টমারের কাছে পাওনা', 'asset', 'current', 'receivable'],
            ['1210', 'ডেডিকেটেড ক্লায়েন্টের কাছে পাওনা', 'asset', 'current', 'dedicated_receivable'],
            ['1300', 'মজুদ মাল', 'asset', 'current', 'inventory'],
            ['1400', 'উৎসে কাটা কর (AIT)', 'asset', 'current', 'ait'],
            ['1450', 'অগ্রিম দেওয়া (ভাড়া, বেতন)', 'asset', 'current', null],
            ['1500', 'যন্ত্রপাতি ও স্থায়ী সম্পদ', 'asset', 'fixed', 'fixed_assets'],
            ['2100', 'সাপ্লায়ারের পাওনা', 'liability', 'current', 'payable'],
            ['2200', 'রিসেলারের জমা ব্যালেন্স', 'liability', 'current', 'reseller_balance'],
            ['2300', 'কাস্টমারের জামানত', 'liability', 'current', 'deposits'],
            ['2400', 'সরকারকে দিতে হবে (VAT)', 'liability', 'current', 'vat_payable'],
            ['2500', 'ঋণ', 'liability', 'long', null],
            ['3100', 'মালিকের মূলধন', 'equity', null, 'capital'],
            ['3200', 'মালিকের উত্তোলন', 'equity', null, 'drawings'],
            ['3900', 'শুরুর ব্যালেন্স', 'equity', null, 'opening_equity'],
            ['4100', 'ইন্টারনেট বিল', 'income', 'operating', 'internet_income'],
            ['4110', 'ডেডিকেটেড ব্যান্ডউইথ বিল', 'income', 'operating', 'dedicated_income'],
            ['4120', 'সংযোগ ফি', 'income', 'operating', 'connection_income'],
            ['4130', 'ডিভাইস ভাড়া', 'income', 'operating', 'rent_income'],
            ['4200', 'মাল বিক্রি', 'income', 'operating', 'sales_income'],
            ['4300', 'অন্যান্য সার্ভিস চার্জ', 'income', 'operating', 'service_income'],
            ['4800', 'ছাড় ও মওকুফ', 'income', 'contra', 'discount'],
            ['4900', 'অন্যান্য আয়', 'income', 'other', 'other_income'],
            ['5100', 'ব্যান্ডউইথ (Upstream)', 'expense', 'direct', 'bandwidth'],
            ['5200', 'বিক্রি হওয়া মালের দাম', 'expense', 'direct', 'cogs'],
            ['5300', 'কাস্টমারের লাইনে খরচ হওয়া মাল', 'expense', 'direct', 'material'],
            ['5400', 'রিসেলার কমিশন', 'expense', 'direct', 'reseller_commission'],
            ['5500', 'নষ্ট ও হারানো মাল', 'expense', 'direct', 'stock_loss'],
            ['6100', 'বেতন ও মজুরি', 'expense', 'operating', 'salary'],
            ['6110', 'অফিস ভাড়া', 'expense', 'operating', null],
            ['6120', 'বিদ্যুৎ বিল', 'expense', 'operating', null],
            ['6130', 'যাতায়াত ও জ্বালানি', 'expense', 'operating', null],
            ['6140', 'মেরামত ও রক্ষণাবেক্ষণ', 'expense', 'operating', null],
            ['6150', 'বিজ্ঞাপন ও প্রচার', 'expense', 'operating', null],
            ['6160', 'মোবাইল, SMS ও সফটওয়্যার', 'expense', 'operating', null],
            ['6170', 'অফিস খরচ (আপ্যায়ন, স্টেশনারি)', 'expense', 'operating', null],
            ['6180', 'লাইসেন্স ও সরকারি ফি', 'expense', 'operating', null],
            ['6190', 'ব্যাংক ও গেটওয়ে চার্জ', 'expense', 'operating', 'bank_charge'],
            ['6900', 'অন্যান্য খরচ', 'expense', 'operating', 'other_expense'],
        ];
        DB::table('accounts')->insert(array_map(fn ($a) => ['code' => $a[0], 'name' => $a[1], 'type' => $a[2], 'subtype' => $a[3], 'system_key' => $a[4],
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now], $chart));

        $money = [
            ['1010', 'অফিস ক্যাশ', 'cash', ['cash']],
            ['1020', 'ব্যাংক', 'bank', ['bank']],
            ['1030', 'bKash', 'mobile', ['bkash']],
            ['1040', 'Nagad', 'mobile', ['nagad']],
            ['1050', 'অনলাইন গেটওয়ে', 'gateway', ['gw_bkash', 'gw_nagad', 'gw_sslcommerz', 'gw_test']],
        ];
        foreach ($money as [$code, $name, $type, $methods]) {
            $id = DB::table('accounts')->insertGetId(['code' => $code, 'name' => $name, 'type' => 'asset', 'subtype' => 'cash', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('money_accounts')->insert(['account_id' => $id, 'name' => $name, 'type' => $type, 'methods' => json_encode($methods), 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::table('customer_devices', fn (Blueprint $table) => $table->dropColumn(['deposit_source', 'refund_to', 'refund_account_id']));
        Schema::table('vendors', fn (Blueprint $table) => $table->dropColumn(['monthly_bill', 'monthly_account_id']));
        Schema::table('vendor_payments', fn (Blueprint $table) => $table->dropColumn(['money_account_id', 'status', 'void_reason']));
        Schema::table('product_sales', fn (Blueprint $table) => $table->dropColumn(['money_account_id', 'cancelled_at']));
        Schema::table('reseller_transactions', fn (Blueprint $table) => $table->dropColumn('money_account_id'));
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('money_account_id'));
        foreach (['dedicated_payments', 'dedicated_invoice_items', 'dedicated_invoices', 'dedicated_links', 'dedicated_clients', 'vendor_bills', 'cash_counts',
            'settlements', 'vouchers', 'journal_lines', 'journal_entries', 'money_accounts', 'accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
