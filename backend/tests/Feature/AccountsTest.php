<?php

namespace Tests\Feature;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\DedicatedClient;
use App\Modules\Accounts\Models\DedicatedInvoice;
use App\Modules\Accounts\Models\JournalEntry;
use App\Modules\Accounts\Models\JournalLine;
use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Accounts\Models\Settlement;
use App\Modules\Accounts\Models\VendorBill;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\AccountReports;
use App\Modules\Accounts\Services\Journal;
use App\Modules\Accounts\Services\Wallets;
use App\Modules\Billing\Models\CustomerTransaction;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Inventory\Models\CustomerDevice;
use App\Modules\Inventory\Models\InventorySerial;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Vendor;
use App\Modules\Inventory\Models\VendorPayment;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** ধাপ ৭: অ্যাকাউন্টস — অটো জার্নাল, টাকার হিসাব, ভাউচার ও অনুমোদন, স্টাফের হাতের টাকা, ভেন্ডর বিল, ডেডিকেটেড ক্লায়েন্ট, শেষ হিসাব, রিপোর্ট, অনুমতি */
class AccountsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private Branch $branch;

    private Area $area;

    private Package $package;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $zone = Zone::create(['branch_id' => $this->branch->id, 'name' => 'উত্তরা']);
        $this->area = Area::create(['zone_id' => $zone->id, 'name' => 'সেক্টর ১০']);
        $this->package = Package::create(['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000,
            'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        $this->admin = $this->actingAsRole('admin');
    }

    // ── সাহায্যকারী ─────────────────────────────────────

    private function actingAsRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->as($user);

        return $user;
    }

    private function as(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function customer(string $mobile = '01711000001', array $extra = [], ?Branch $branch = null): Customer
    {
        $id = $this->postJson(self::API.'/customers', ['name' => 'করিম', 'mobile' => $mobile, 'address' => 'ঢাকা', 'branch_id' => ($branch ?? $this->branch)->id,
            'zone_id' => $branch ? null : $this->area->zone_id, 'area_id' => $branch ? null : $this->area->id] + $extra)->assertCreated()->json('data.id');
        $this->postJson(self::API."/customers/{$id}/services", ['package_id' => $this->package->id, 'username' => 'u'.$mobile,
            'password' => 'pppsecret', 'start_date' => today()->toDateString(), 'first_bill' => 'full'])->assertCreated();

        return Customer::findOrFail($id);
    }

    private function money(string $method, ?int $branch = null): MoneyAccount
    {
        return MoneyAccount::where('branch_id', $branch)->get()->first(fn ($m) => in_array($method, $m->methods, true));
    }

    /** খাতের ব্যালেন্স, স্বাভাবিক দিকে + (আয় ও দেনায় credit) */
    private function bal(string $key): float
    {
        $account = Account::where('system_key', $key)->firstOrFail();

        return round(app(Journal::class)->balance($account->id) * (in_array($account->type, Account::DEBIT_TYPES, true) ? 1 : -1), 2);
    }

    private function cash(MoneyAccount $money): float
    {
        return app(Journal::class)->balance($money->account_id);
    }

    /** প্রতিটা এন্ট্রি সমান, আর নিয়ন্ত্রণ খাতগুলো নিজের লেজারের যোগফলের সমান */
    private function assertBooksMatch(): void
    {
        $off = JournalLine::groupBy('journal_entry_id')->selectRaw('journal_entry_id, ROUND(SUM(debit) - SUM(credit), 2) AS d')->get()->filter(fn ($r) => (float) $r->d !== 0.0);
        $this->assertCount(0, $off, 'কোনো এন্ট্রির ডেবিট ও ক্রেডিট সমান নয়');
        $this->assertSame(round((float) Customer::withoutGlobalScopes()->sum('balance'), 2), $this->bal('receivable'), 'কাস্টমারের পাওনা');
        $this->assertSame(round((float) Vendor::sum('balance'), 2), $this->bal('payable'), 'সাপ্লায়ারের পাওনা');
        $this->assertSame(round((float) Reseller::withoutGlobalScopes()->sum('balance'), 2), $this->bal('reseller_balance'), 'রিসেলারের ব্যালেন্স');
        $this->assertSame(round((float) DedicatedClient::sum('balance'), 2), $this->bal('dedicated_receivable'), 'ডেডিকেটেড পাওনা');
        $this->assertSame(round((float) CustomerDevice::where('deposit_refunded', false)->sum('deposit'), 2), $this->bal('deposits'), 'জামানত');
        $stock = StockBalance::with('product')->get()->sum(fn ($b) => $b->quantity * $b->product->avg_cost);
        $this->assertEqualsWithDelta(round($stock, 2), $this->bal('inventory'), 0.05, 'মজুদ মাল');
        $trial = app(AccountReports::class)->build('trial', ['to' => now()->addMonths(6)->toDateString()], null);
        $this->assertSame($trial['totals']['debit'], $trial['totals']['credit']);
        $balance = app(AccountReports::class)->build('balance', ['to' => now()->addMonths(6)->toDateString()], null)['summary'];
        $this->assertSame($balance['assets'], round($balance['liabilities'] + $balance['equity'], 2));
    }

    // ── অটো জার্নাল ─────────────────────────────────────

    public function test_customer_bill_payment_waiver_and_voids_post_balanced_journals(): void
    {
        Setting::put('billing', 'vat_percent', 5);
        $c = $this->customer('01711000001', ['previous_due' => 0]);
        $invoice = Invoice::where('customer_id', $c->id)->firstOrFail();
        $this->assertSame($invoice->total, $this->bal('receivable'));
        $this->assertSame($invoice->vat, $this->bal('vat_payable'));
        $this->assertSame($invoice->subtotal, $this->bal('internet_income'));

        // সংযোগ ফি ও আগের বকেয়া আলাদা খাতে
        $extra = $this->postJson(self::API."/customers/{$c->id}/invoices", ['due_date' => today()->toDateString(), 'discount' => 100, 'items' => [
            ['description' => 'সংযোগ ফি', 'amount' => 1500, 'item_type' => 'otc'], ['description' => 'আগের বকেয়া', 'amount' => 700, 'item_type' => 'previous_due']]])->assertCreated()->json('data.id');
        $this->assertSame(1500.0, $this->bal('connection_income'));
        $this->assertSame(700.0, $this->bal('opening_equity'));
        $this->assertSame(-100.0, $this->bal('discount')); // আয়ের উল্টো দিক
        $this->assertBooksMatch();

        // বিকাশ বিকাশের হিসাবে, নগদ অফিস ক্যাশে (অফিসের ইউজার)
        $paid = $this->postJson(self::API."/customers/{$c->id}/payments", ['amount' => 500, 'method' => 'bkash', 'reference' => 'TRX1'])->assertCreated()->json('data.id');
        $this->postJson(self::API."/customers/{$c->id}/payments", ['amount' => 300, 'method' => 'cash'])->assertCreated();
        $this->assertSame([500.0, 300.0], [$this->cash($this->money('bkash')), $this->cash($this->money('cash'))]);
        // হাতে বাছা হিসাব
        $bank = $this->money('bank');
        $this->postJson(self::API."/customers/{$c->id}/payments", ['amount' => 200, 'method' => 'cash', 'money_account_id' => $bank->id])->assertCreated();
        $this->assertSame(200.0, $this->cash($bank));
        $this->postJson(self::API."/customers/{$c->id}/payments", ['amount' => 200, 'method' => 'cash', 'money_account_id' => 999])->assertStatus(422);
        $this->assertBooksMatch();

        $this->postJson(self::API."/billing/payments/{$paid}/void", ['reason' => 'ভুল'])->assertOk();
        $this->assertSame(0.0, $this->cash($this->money('bkash')));
        $this->postJson(self::API."/billing/invoices/{$extra}/waive", ['amount' => 50, 'reason' => 'অনুরোধ'])->assertOk();
        $this->assertSame(-150.0, $this->bal('discount'));
        $this->assertBooksMatch();

        // মওকুফ হওয়া বিল বাতিল: ছাড় আর মওকুফ দুটোই উল্টে যায় (আগে বিলে বসা টাকা সরে)
        foreach (Payment::where('status', 'verified')->pluck('id') as $id) {
            $this->postJson(self::API."/billing/payments/{$id}/void", ['reason' => 'ভুল'])->assertOk();
        }
        $this->postJson(self::API."/billing/invoices/{$extra}/cancel", ['reason' => 'ভুল বিল'])->assertOk();
        $this->assertSame([0.0, 0.0, 0.0], [$this->bal('discount'), $this->bal('connection_income'), $this->bal('opening_equity')]);
        $this->assertBooksMatch();
        $this->assertSame(CustomerTransaction::count(), JournalEntry::where('source', 'like', 'ct:%')->count());
    }

    public function test_reseller_balance_and_commission_match_the_ledger(): void
    {
        $user = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('reseller');
        $reseller = Reseller::create(['user_id' => $user->id, 'branch_id' => $this->branch->id, 'name' => 'রহিম নেট', 'mobile' => '01811000001', 'commission_type' => 'percent', 'commission_value' => 20, 'status' => 'active']);
        $c = $this->customer('01711000002', ['reseller_id' => $reseller->id]);
        $this->postJson(self::API."/resellers/{$reseller->id}/topup", ['amount' => 5000, 'method' => 'bkash', 'reference' => 'RT1'])->assertOk();
        $this->assertSame(5000.0, $this->cash($this->money('bkash')));
        $this->assertBooksMatch();

        $this->as($user);
        $this->postJson("/api/v1/reseller/customers/{$c->id}/recharge", [])->assertSuccessful();
        $this->as($this->admin);
        $this->assertLessThan(5000, $reseller->refresh()->balance);
        $this->assertBooksMatch();
        $this->assertSame(0.0, $this->bal('receivable'));

        $this->postJson(self::API."/resellers/{$reseller->id}/adjust", ['amount' => -1000, 'reason' => 'টাকা ফেরত', 'money_account_id' => $this->money('cash')->id])->assertOk();
        $this->assertSame(-1000.0, $this->cash($this->money('cash')));
        $this->postJson(self::API."/resellers/{$reseller->id}/adjust", ['amount' => 100, 'reason' => 'বোনাস'])->assertOk();
        $this->assertSame(100.0, $this->bal('other_expense'));
        $this->assertBooksMatch();
    }

    public function test_purchases_stock_sales_and_deposits_post_to_the_right_accounts(): void
    {
        [$cable, $onu, $store, $vendor] = $this->stocked();
        $this->assertSame(8000.0, $this->bal('inventory'));
        $this->assertSame(13000.0, $this->bal('payable'));
        $this->assertBooksMatch();

        // সাপ্লায়ারকে ব্যাংক থেকে টাকা, তারপর ভুল বলে বাতিল
        $this->postJson(self::API."/accounts/vendors/{$vendor->id}/payments", ['amount' => 3000, 'date' => today()->toDateString(), 'method' => 'bank'])->assertCreated()->assertJsonPath('data.balance', 10000);
        $this->assertSame(-3000.0, $this->cash($this->money('bank')));
        $payment = VendorPayment::firstOrFail();
        $this->postJson(self::API."/accounts/vendor-payments/{$payment->id}/void", ['reason' => 'দুবার লেখা'])->assertOk()->assertJsonPath('data.balance', 13000);
        $this->postJson(self::API."/accounts/vendor-payments/{$payment->id}/void", ['reason' => 'আবার'])->assertStatus(409);
        $this->assertSame(0.0, $this->cash($this->money('bank')));
        $this->assertBooksMatch();

        // শুরুর স্টক এক এন্ট্রিতে, নষ্ট মাল খরচে
        $this->postJson(self::API.'/inventory/stock/opening', ['warehouse_id' => $store->id, 'items' => [['product_id' => $cable->id, 'quantity' => 100, 'unit_cost' => 10]]])->assertSuccessful();
        $this->postJson(self::API.'/inventory/stock/damage', ['warehouse_id' => $store->id, 'note' => 'কাটা', 'items' => [['product_id' => $cable->id, 'quantity' => 10]]])->assertSuccessful();
        $this->assertSame(100.0, $this->bal('stock_loss'));
        $this->assertBooksMatch();

        // বাইরের ক্রেতার কাছে নগদ বিক্রি, পরে বাতিল
        $sale = $this->postJson(self::API.'/inventory/sales', ['buyer_name' => 'বাইরের ক্রেতা', 'warehouse_id' => $store->id, 'date' => today()->toDateString(), 'paid' => 400, 'method' => 'cash',
            'items' => [['product_id' => $cable->id, 'quantity' => 20, 'unit_price' => 20]]])->assertCreated()->json('data.id');
        $this->assertSame([400.0, 200.0, 400.0], [$this->bal('sales_income'), $this->bal('cogs'), $this->cash($this->money('cash'))]);
        $this->postJson(self::API."/inventory/sales/{$sale}/cancel", ['reason' => 'ফেরত'])->assertOk();
        $this->assertSame([0.0, 0.0, 0.0], [$this->bal('sales_income'), $this->bal('cogs'), $this->cash($this->money('cash'))]);
        $this->assertBooksMatch();

        // কাস্টমারকে বাকিতে বিক্রি: নগদ অংশ ক্যাশে, বাকিটা কাস্টমারের বিলে
        $c = $this->customer();
        $this->postJson(self::API.'/inventory/sales', ['customer_id' => $c->id, 'warehouse_id' => $store->id, 'date' => today()->toDateString(), 'paid' => 500, 'method' => 'cash',
            'items' => [['product_id' => $onu->id, 'quantity' => 1, 'unit_price' => 2000, 'serial_ids' => [InventorySerial::where('serial', 'ONU-A2')->value('id')]]]])->assertCreated();
        $this->assertSame([2000.0, 1500.0], [$this->bal('sales_income'), $this->bal('cogs')]);
        $this->assertBooksMatch();

        // ইনস্টলেশন: ক্যাবল ও ONU খরচে, জামানত দেনায়
        $this->postJson(self::API.'/inventory/stock/install', ['customer_id' => $c->id, 'warehouse_id' => $store->id, 'deposit' => 500, 'ownership' => 'free',
            'items' => [['product_id' => $onu->id, 'serial_ids' => [InventorySerial::where('serial', 'ONU-A1')->value('id')], 'quantity' => 1], ['product_id' => $cable->id, 'quantity' => 50]]])->assertSuccessful();
        $this->assertSame([2000.0, 500.0], [$this->bal('material'), $this->bal('deposits')]);
        $this->assertBooksMatch();

        // ফেরত: ভালো ONU গুদামে (খরচ কমে), জামানত কাস্টমারের বকেয়ায় বসে
        $device = CustomerDevice::where('deposit', 500)->firstOrFail();
        $due = $c->refresh()->balance;
        $this->postJson(self::API."/inventory/devices/{$device->id}/return", ['warehouse_id' => $store->id, 'damaged' => false, 'refund_to' => 'balance'])->assertOk();
        $this->assertSame(round($due - 500, 2), $c->refresh()->balance);
        $this->assertSame([500.0, 0.0], [$this->bal('material'), $this->bal('deposits')]);
        $this->assertBooksMatch();
        $deposit = Payment::where('method', 'deposit')->firstOrFail();
        $this->postJson(self::API."/billing/payments/{$deposit->id}/void", ['reason' => 'x'])->assertStatus(409);
    }

    public function test_deposit_can_be_refunded_in_cash_later_or_kept(): void
    {
        [, $onu, $store] = $this->stocked();
        $c = $this->customer();
        foreach (['ONU-A1', 'ONU-A2'] as $serial) {
            $this->postJson(self::API.'/inventory/stock/install', ['customer_id' => $c->id, 'warehouse_id' => $store->id, 'deposit' => 400,
                'items' => [['product_id' => $onu->id, 'quantity' => 1, 'serial_ids' => [InventorySerial::where('serial', $serial)->value('id')]]]])->assertSuccessful();
        }
        [$a, $b] = CustomerDevice::orderBy('id')->get()->all();
        $this->putJson(self::API."/inventory/devices/{$a->id}", ['ownership' => 'free', 'deposit' => 900])->assertStatus(409); // হিসাবে উঠে গেছে
        $this->postJson(self::API."/inventory/devices/{$a->id}/deposit", ['refund_to' => 'cash'])->assertStatus(409); // এখনো লাগানো
        $this->postJson(self::API."/inventory/devices/{$a->id}/return", ['warehouse_id' => $store->id, 'damaged' => true])->assertOk();
        $this->assertSame(800.0, $this->bal('deposits'));
        $this->assertBooksMatch();

        $this->postJson(self::API."/inventory/devices/{$a->id}/deposit", ['refund_to' => 'cash', 'refund_account_id' => $this->money('bank')->id])->assertOk();
        $this->postJson(self::API."/inventory/devices/{$a->id}/deposit", ['refund_to' => 'cash'])->assertStatus(409);
        $this->assertSame(-400.0, $this->cash($this->money('bank')));
        $this->postJson(self::API."/inventory/devices/{$b->id}/lost", ['note' => 'চুরি', 'keep_deposit' => true])->assertOk();
        $this->assertSame([0.0, 400.0], [$this->bal('deposits'), $this->bal('other_income')]);
        $this->assertBooksMatch();
    }

    public function test_sync_backfills_missing_entries_once(): void
    {
        $c = $this->customer();
        $this->postJson(self::API."/customers/{$c->id}/payments", ['amount' => 300, 'method' => 'cash'])->assertCreated();
        $before = JournalEntry::count();
        JournalEntry::query()->get()->each->delete();
        $this->assertSame(0, JournalLine::count());

        $this->artisan('accounts:sync', ['--all' => true])->assertSuccessful();
        $this->assertSame($before, JournalEntry::count());
        $this->assertBooksMatch();
        $this->artisan('accounts:sync')->assertSuccessful();
        $this->assertSame($before, JournalEntry::count());

        // আটকে গেলে অ্যালার্ট, ঠিক হলে নিজে যায় — আর আটকানো সারিটা পরে আবার চেষ্টা হয়
        JournalEntry::where('source', 'ct:1')->first()->delete();
        Account::where('system_key', 'receivable')->update(['system_key' => 'broken']);
        app()->forgetInstance(Journal::class);
        $this->artisan('accounts:sync', ['--all' => true])->assertFailed();
        $this->assertDatabaseHas('alerts', ['key' => 'accounts:sync', 'resolved_at' => null]);
        Account::where('system_key', 'broken')->update(['system_key' => 'receivable']);
        $this->artisan('accounts:sync')->assertSuccessful();
        $this->assertSame($before, JournalEntry::count());
        $this->assertDatabaseMissing('alerts', ['key' => 'accounts:sync', 'resolved_at' => null]);
    }

    // ── টাকার হিসাব ─────────────────────────────────────

    public function test_money_accounts_opening_balance_methods_and_branch_visibility(): void
    {
        $data = ['name' => 'সিটি ব্যাংক', 'type' => 'bank', 'bank_name' => 'City Bank', 'account_number' => '1234', 'methods' => ['bank'], 'opening_balance' => 50000, 'opening_date' => '2026-12-01'];
        $id = $this->postJson(self::API.'/accounts/money', $data)->assertCreated()->json('data.id');
        $bank = MoneyAccount::findOrFail($id);
        $this->assertSame([50000.0, 50000.0], [$this->cash($bank), $this->bal('opening_equity')]);
        $this->assertSame([], MoneyAccount::where('name', 'ব্যাংক')->first()->methods); // মাধ্যমটা নতুন হিসাবে সরেছে
        // শুরুর ব্যালেন্স বদলালে আগেরটা মুছে নতুন
        $this->putJson(self::API."/accounts/money/{$id}", ['opening_balance' => 45000] + $data)->assertOk();
        $this->assertSame(45000.0, $this->cash($bank));
        $this->assertSame(1, JournalEntry::where('source', "ma:{$id}:opening")->count());
        $this->putJson(self::API."/accounts/money/{$id}", ['is_active' => false, 'opening_balance' => 45000] + $data)->assertStatus(409); // টাকা আছে
        $this->putJson(self::API.'/accounts/money/'.$this->money('cash')->id, ['name' => 'অফিস ক্যাশ', 'type' => 'cash', 'is_active' => false])->assertStatus(409); // শেষ ক্যাশ

        // ব্রাঞ্চের নিজের ক্যাশ: ওই ব্রাঞ্চের টাকা সেখানে যায়
        $other = Branch::create(['code' => 'B2', 'name' => 'শাখা ২']);
        $own = MoneyAccount::findOrFail($this->postJson(self::API.'/accounts/money', ['name' => 'শাখা ক্যাশ', 'type' => 'cash', 'branch_id' => $other->id, 'methods' => ['cash']])->assertCreated()->json('data.id'));
        $this->assertSame(['cash'], $this->money('cash')->methods);
        $c = $this->customer('01711000009', [], $other);
        $this->postJson(self::API."/customers/{$c->id}/payments", ['amount' => 250, 'method' => 'cash'])->assertCreated();
        $this->assertSame([250.0, 0.0], [$this->cash($own), $this->cash($this->money('cash'))]);

        $this->actingAsRole('accountant', ['branch_id' => $this->branch->id]);
        $names = array_column($this->getJson(self::API.'/money-accounts')->assertOk()->json('data'), 'name');
        $this->assertNotContains('শাখা ক্যাশ', $names);
        $this->assertContains('সিটি ব্যাংক', $names);
        $this->getJson(self::API."/accounts/money/{$own->id}/counts")->assertNotFound();
        $this->putJson(self::API."/accounts/money/{$id}", $data)->assertForbidden(); // সবার হিসাব ব্রাঞ্চ থেকে বদলানো যায় না
        $this->getJson(self::API.'/accounts/summary')->assertOk()->assertJsonPath('data.receivable', 0); // অন্য ব্রাঞ্চের পাওনা দেখে না
        $this->assertSame(0, $this->getJson(self::API.'/accounts/journal')->assertOk()->json('meta.total'));
    }

    public function test_chart_of_accounts_rules(): void
    {
        $id = $this->postJson(self::API.'/accounts/chart', ['name' => 'গাড়ির তেল', 'type' => 'expense', 'subtype' => 'operating'])->assertCreated()->json('data.id');
        $this->putJson(self::API."/accounts/chart/{$id}", ['name' => 'জ্বালানি', 'type' => 'expense'])->assertOk()->assertJsonPath('data.name', 'জ্বালানি');
        $system = Account::where('system_key', 'receivable')->first();
        $this->putJson(self::API."/accounts/chart/{$system->id}", ['name' => $system->name, 'type' => 'asset', 'is_active' => false])->assertStatus(422);
        $this->putJson(self::API."/accounts/chart/{$system->id}", ['name' => $system->name, 'type' => 'expense'])->assertStatus(422);
        $this->deleteJson(self::API."/accounts/chart/{$system->id}")->assertStatus(409);
        $this->deleteJson(self::API."/accounts/chart/{$id}")->assertOk();
        $this->assertCount(Account::count(), $this->getJson(self::API.'/accounts/chart')->assertOk()->json('data'));
    }

    // ── ভাউচার ─────────────────────────────────────

    public function test_expense_income_transfer_and_manual_journal(): void
    {
        [$cash, $bank] = [$this->money('cash'), $this->money('bank')];
        $capital = Account::where('system_key', 'capital')->value('id');
        $rent = Account::where('name', 'অফিস ভাড়া')->value('id');
        $today = today()->toDateString();
        $post = fn (array $data) => $this->postJson(self::API.'/accounts/vouchers', $data + ['date' => $today]);

        $post(['type' => 'income', 'amount' => 100000, 'account_id' => $capital, 'money_account_id' => $bank->id, 'payee' => 'মালিক'])->assertCreated();
        $post(['type' => 'transfer', 'amount' => 20000, 'money_account_id' => $bank->id, 'to_money_account_id' => $cash->id, 'fee' => 50])->assertCreated();
        $this->assertSame([80000.0, 19950.0, 50.0], [$this->cash($bank), $this->cash($cash), $this->bal('bank_charge')]);
        $expense = $post(['type' => 'expense', 'amount' => 12000, 'account_id' => $rent, 'money_account_id' => $cash->id, 'note' => 'ডিসেম্বরের ভাড়া'])->assertCreated()->json('data.id');
        $this->assertSame(7950.0, $this->cash($cash));
        $post(['type' => 'journal', 'note' => 'ঠিক করা', 'lines' => [['account_id' => $rent, 'credit' => 2000], ['account_id' => Account::where('system_key', 'salary')->value('id'), 'debit' => 2000]]])->assertCreated();
        $this->assertSame(2000.0, $this->bal('salary'));
        $this->assertBooksMatch();

        // ভুল ইনপুট
        $post(['type' => 'expense', 'amount' => 10, 'account_id' => Account::where('system_key', 'receivable')->value('id'), 'money_account_id' => $cash->id])->assertStatus(422); // নিয়ন্ত্রণ খাত
        $post(['type' => 'expense', 'amount' => 10, 'account_id' => $cash->account_id, 'money_account_id' => $cash->id])->assertStatus(422); // টাকার হিসাব খরচের খাত নয়
        $post(['type' => 'expense', 'amount' => 10, 'account_id' => $rent])->assertStatus(422); // কোথা থেকে নেই
        $post(['type' => 'transfer', 'amount' => 10, 'money_account_id' => $cash->id, 'to_money_account_id' => $cash->id])->assertStatus(422);
        $post(['type' => 'journal', 'note' => 'x', 'lines' => [['account_id' => $rent, 'credit' => 5], ['account_id' => $capital, 'debit' => 4]]])->assertStatus(422);
        $post(['type' => 'expense', 'amount' => 10, 'account_id' => $rent, 'money_account_id' => $cash->id, 'date' => '2026-12-11'])->assertStatus(422);

        // রসিদ
        Storage::fake('local');
        $this->postJson(self::API."/accounts/vouchers/{$expense}/attachment", ['file' => UploadedFile::fake()->image('memo.jpg')])->assertOk();
        $this->get(self::API."/accounts/vouchers/{$expense}/attachment")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->getJson(self::API."/accounts/vouchers/{$expense}")->assertOk()->assertJsonPath('data.attachment_name', 'memo.jpg')->assertJsonCount(2, 'data.lines');

        // বাতিল: উল্টো এন্ট্রি, আগেরটা থেকে যায়
        $this->postJson(self::API."/accounts/vouchers/{$expense}/cancel", ['reason' => 'দুবার'])->assertOk();
        $this->postJson(self::API."/accounts/vouchers/{$expense}/cancel", ['reason' => 'আবার'])->assertStatus(409);
        $this->assertSame(19950.0, $this->cash($cash));
        $this->assertSame(2, JournalEntry::where('source', 'like', "v:{$expense}%")->count());
        $this->getJson(self::API.'/accounts/vouchers?filter[type]=expense')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('meta.amount', 0);
        $this->assertBooksMatch();
    }

    public function test_large_expense_waits_for_approval(): void
    {
        $rent = Account::where('name', 'অফিস ভাড়া')->value('id');
        $data = ['type' => 'expense', 'amount' => 8000, 'account_id' => $rent, 'money_account_id' => $this->money('cash')->id, 'date' => today()->toDateString(), 'note' => 'ভাড়া'];
        $accountant = $this->actingAsRole('accountant');
        $this->postJson(self::API.'/accounts/vouchers', ['amount' => 4000] + $data)->assertCreated()->assertJsonPath('data.status', 'approved'); // সীমার ভেতরে
        $first = $this->postJson(self::API.'/accounts/vouchers', $data)->assertStatus(202)->assertJsonPath('data.status', 'pending')->json('data.id');
        $second = $this->postJson(self::API.'/accounts/vouchers', $data)->assertStatus(202)->json('data.id');
        $this->assertSame(-4000.0, $this->cash($this->money('cash')));
        $this->postJson(self::API."/accounts/vouchers/{$first}/cancel", ['reason' => 'x'])->assertStatus(409);
        $this->putJson(self::API.'/accounts/settings', ['expense_approval_above' => 999999, 'wallet_scope' => 'staff', 'dedicated_auto' => true])->assertForbidden(); // সীমা নিজে বাড়াতে পারে না
        [$one, $two] = [ApprovalRequest::where('ref_id', $first)->value('id'), ApprovalRequest::where('ref_id', $second)->value('id')];
        $this->postJson(self::API."/approvals/{$one}/approve")->assertForbidden();

        $this->as($this->admin);
        $this->postJson(self::API."/approvals/{$one}/approve")->assertOk();
        $this->postJson(self::API."/approvals/{$two}/reject", ['note' => 'এ মাসে নয়'])->assertOk();
        $this->assertSame(['approved', 'rejected'], [Voucher::find($first)->status, Voucher::find($second)->status]);
        $this->assertSame(-12000.0, $this->cash($this->money('cash')));

        $this->as($accountant);
        $third = $this->postJson(self::API.'/accounts/vouchers', $data)->assertStatus(202)->json('data.id');
        $this->postJson(self::API.'/approvals/'.ApprovalRequest::where('ref_id', $third)->value('id').'/cancel')->assertOk();
        $this->assertSame('cancelled', Voucher::find($third)->status);
        $this->assertBooksMatch();
    }

    public function test_locked_period_refuses_vouchers_and_moves_auto_entries_forward(): void
    {
        $this->putJson(self::API.'/accounts/settings', ['expense_approval_above' => 5000, 'wallet_scope' => 'staff', 'dedicated_auto' => true, 'locked_until' => '2026-12-05'])->assertOk();
        $rent = Account::where('name', 'অফিস ভাড়া')->value('id');
        $data = ['type' => 'expense', 'amount' => 100, 'account_id' => $rent, 'money_account_id' => $this->money('cash')->id];
        $this->postJson(self::API.'/accounts/vouchers', ['date' => '2026-12-05'] + $data)->assertStatus(422);
        $this->postJson(self::API.'/accounts/vouchers', ['date' => '2026-12-06'] + $data)->assertCreated();
        // আগের তারিখের পেমেন্ট নেওয়া যায়, হিসাবে ওঠে খোলা দিনে
        $c = $this->customer();
        $this->postJson(self::API."/customers/{$c->id}/payments", ['amount' => 300, 'method' => 'cash', 'paid_at' => '2026-12-02'])->assertCreated();
        $this->assertSame('2026-12-06', JournalEntry::where('type', 'payment')->first()->date->toDateString());
        $this->putJson(self::API.'/accounts/money/'.$this->money('bank')->id, ['name' => 'ব্যাংক', 'type' => 'bank', 'opening_balance' => 500, 'opening_date' => '2026-12-01'])->assertStatus(422);
    }

    public function test_cash_count_records_and_adjusts_the_difference(): void
    {
        $cash = $this->money('cash');
        $c = $this->customer();
        $this->postJson(self::API."/customers/{$c->id}/payments", ['amount' => 1000, 'method' => 'cash'])->assertCreated();
        $this->postJson(self::API."/accounts/money/{$cash->id}/counts", ['counted' => 1000])->assertCreated()->assertJsonPath('data.difference', 0);
        $this->postJson(self::API."/accounts/money/{$cash->id}/counts", ['counted' => 980, 'note' => 'খুচরা'])->assertCreated()->assertJsonPath('data.voucher_id', null);
        $this->assertSame(1000.0, $this->cash($cash));
        $this->postJson(self::API."/accounts/money/{$cash->id}/counts", ['counted' => 980, 'adjust' => true])->assertCreated();
        $this->assertSame([980.0, 20.0], [$this->cash($cash), $this->bal('other_expense')]);
        $this->getJson(self::API."/accounts/money/{$cash->id}/counts")->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('meta.balance', 980);
    }

    // ── স্টাফের হাতের টাকা ─────────────────────────────────────

    public function test_collector_wallet_settlement_flow(): void
    {
        $c = $this->customer();
        $collector = $this->actingAsRole('collector', ['branch_id' => $this->branch->id]);
        $this->postJson("/api/v1/staff/customers/{$c->id}/payments", ['amount' => 700, 'method' => 'cash'])->assertCreated();
        $this->postJson("/api/v1/staff/customers/{$c->id}/payments", ['amount' => 200, 'method' => 'bkash', 'reference' => 'TX9'])->assertCreated();
        $this->assertSame([0.0, 200.0], [$this->cash($this->money('cash')), $this->cash($this->money('bkash'))]); // নগদ এখনো তার হাতে
        $this->getJson('/api/v1/staff/wallet')->assertOk()->assertJsonPath('data.balance', 700)->assertJsonPath('data.free', 700);

        $this->postJson('/api/v1/staff/wallet/settlements', ['amount' => 800])->assertStatus(409);
        $first = $this->postJson('/api/v1/staff/wallet/settlements', ['amount' => 500, 'note' => 'সন্ধ্যায়'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/staff/wallet/settlements', ['amount' => 300])->assertStatus(409); // অপেক্ষারটা বাদে ২০০ আছে
        $second = $this->postJson('/api/v1/staff/wallet/settlements', ['amount' => 200])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/staff/wallet/settlements/{$second}/cancel")->assertOk();
        $this->getJson(self::API.'/accounts/wallets')->assertStatus(403);

        // অফিস গুনে ৪৫০ পেল
        $accountant = $this->actingAsRole('accountant');
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->admin->id]);
        $this->getJson(self::API.'/accounts/wallets')->assertOk()->assertJsonPath('data.0.balance', 700)->assertJsonPath('data.0.pending', 500)->assertJsonPath('meta.total', 700);
        $this->postJson(self::API."/accounts/settlements/{$first}/approve", ['amount' => 450, 'money_account_id' => $this->money('cash')->id, 'note' => '৫০ কম'])->assertOk();
        $this->postJson(self::API."/accounts/settlements/{$first}/approve", ['amount' => 450, 'money_account_id' => $this->money('cash')->id])->assertStatus(409);
        $this->assertSame([450.0, 250.0], [$this->cash($this->money('cash')), app(Wallets::class)->balance($collector->id)]);

        // সরাসরি জমা; হাতে যা আছে তার বেশি নয়
        $this->postJson(self::API."/accounts/wallets/{$collector->id}/receive", ['amount' => 300, 'money_account_id' => $this->money('cash')->id])->assertStatus(409);
        $this->postJson(self::API."/accounts/wallets/{$collector->id}/receive", ['amount' => 200, 'money_account_id' => $this->money('cash')->id])->assertCreated();
        // হাতের টাকা থেকে খরচ
        $fuel = Account::where('name', 'যাতায়াত ও জ্বালানি')->value('id');
        $spend = fn (int $amount) => $this->postJson(self::API.'/accounts/vouchers', ['type' => 'expense', 'amount' => $amount, 'account_id' => $fuel, 'wallet_user_id' => $collector->id, 'date' => today()->toDateString()]);
        $spend(80)->assertStatus(422);
        $spend(30)->assertCreated();
        $statement = $this->getJson(self::API."/accounts/wallets/{$collector->id}/statement")->assertOk()->json('data');
        $this->assertEquals([20, 700, 680, 4], [$statement['balance'], $statement['in'], $statement['out'], count($statement['rows'])]);
        $this->getJson(self::API.'/accounts/settlements')->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('meta.amount', 650);

        // ভুল পেমেন্ট বাতিল হলে তার হাত থেকেই কমে
        $this->as($this->admin);
        $this->postJson(self::API.'/billing/payments/'.Payment::where('method', 'cash')->value('id').'/void', ['reason' => 'ভুল'])->assertOk();
        $this->assertSame(-680.0, app(Wallets::class)->balance($collector->id));
        $this->assertBooksMatch();
        $this->assertSame(1, Settlement::where('status', 'cancelled')->count());
        $this->assertTrue($accountant->exists);
    }

    public function test_office_wallet_scope_and_reject(): void
    {
        Setting::put('accounts', 'wallet_scope', 'all');
        $c = $this->customer();
        $accountant = $this->actingAsRole('accountant');
        $this->postJson(self::API."/customers/{$c->id}/payments", ['amount' => 600, 'method' => 'cash'])->assertCreated();
        $this->assertSame(600.0, app(Wallets::class)->balance($accountant->id));
        $this->postJson(self::API."/accounts/wallets/{$accountant->id}/receive", ['amount' => 600, 'money_account_id' => $this->money('cash')->id])->assertStatus(422); // নিজেরটা নিজে নয়

        $collector = $this->actingAsRole('collector', ['branch_id' => $this->branch->id]);
        $this->postJson("/api/v1/staff/customers/{$c->id}/payments", ['amount' => 100, 'method' => 'cash'])->assertCreated();
        $id = $this->postJson('/api/v1/staff/wallet/settlements', ['amount' => 100])->assertCreated()->json('data.id');
        $this->as($this->admin);
        $this->postJson(self::API."/accounts/settlements/{$id}/reject", ['note' => 'টাকা পাইনি'])->assertOk();
        $this->assertSame(100.0, app(Wallets::class)->balance($collector->id));
        $this->as($collector);
        $this->getJson('/api/v1/staff/wallet')->assertOk()->assertJsonPath('data.free', 100)->assertJsonPath('data.settlements.0.decision_note', 'টাকা পাইনি');
    }

    // ── ভেন্ডর ও ডেডিকেটেড ─────────────────────────────────────

    public function test_upstream_bills_manual_and_monthly(): void
    {
        $vendor = $this->postJson(self::API.'/accounts/vendors', ['name' => 'Summit', 'type' => 'bandwidth'])->assertCreated()->json('data.id');
        $bill = $this->postJson(self::API."/accounts/vendors/{$vendor}/bills", ['amount' => 90000, 'date' => today()->toDateString(), 'month' => '2026-10', 'bill_no' => 'SM-1'])
            ->assertCreated()->assertJsonPath('data.balance', 90000);
        $this->assertSame(90000.0, $this->bal('bandwidth'));
        $id = VendorBill::first()->id;
        $this->postJson(self::API."/accounts/vendor-bills/{$id}/cancel", ['reason' => 'ভুল'])->assertOk();
        $this->assertSame([0.0, 0.0], [$this->bal('bandwidth'), $this->bal('payable')]);

        $this->putJson(self::API."/accounts/vendors/{$vendor}/monthly", ['monthly_bill' => 80000])->assertOk();
        $this->artisan('accounts:monthly')->assertSuccessful();
        $this->artisan('accounts:monthly')->assertSuccessful();
        $auto = VendorBill::where('is_auto', true)->get();
        $this->assertCount(1, $auto);
        $this->assertSame(['2026-11-30', '2026-11-01', 80000.0], [$auto[0]->date->toDateString(), $auto[0]->month->toDateString(), $auto[0]->amount]);
        $this->postJson(self::API."/accounts/vendor-bills/{$auto[0]->id}/cancel", ['reason' => 'আলাদা বিল আসবে'])->assertOk();
        $this->artisan('accounts:monthly')->assertSuccessful();
        $this->assertSame(1, VendorBill::where('is_auto', true)->count()); // ইচ্ছা করে বাতিল করলে আর হয় না
        $this->getJson(self::API.'/accounts/vendor-bills')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('meta.amount', 0);
        $this->assertBooksMatch();
        $this->assertTrue($bill->json('success'));
    }

    /** মূসক-৬.১: ক্রয়ে ভ্যাট ও সরবরাহকারীর চালান */
    public function test_vendor_bill_keeps_vat_and_supplier_challan(): void
    {
        $vendor = $this->postJson(self::API.'/accounts/vendors', ['name' => 'Summit', 'type' => 'bandwidth', 'bin' => '004123456789'])
            ->assertCreated()->assertJsonPath('data.bin', '004123456789')->json('data.id');
        $this->postJson(self::API."/accounts/vendors/{$vendor}/bills", ['amount' => 11500, 'date' => today()->toDateString(),
            'bill_no' => 'SM-2', 'vat_amount' => 1500, 'supplier_challan_no' => 'CH-9'])->assertCreated();
        $bill = VendorBill::latest('id')->first();
        $this->assertSame([1500.0, 'CH-9'], [$bill->vat_amount, $bill->supplier_challan_no]);
        $this->getJson(self::API.'/accounts/vendor-bills')->assertOk()->assertJsonPath('data.0.vat_amount', 1500)
            ->assertJsonPath('data.0.supplier_challan_no', 'CH-9');

        $this->postJson(self::API."/accounts/vendors/{$vendor}/bills", ['amount' => 1000, 'date' => today()->toDateString(), 'vat_amount' => 1200])
            ->assertStatus(422)->assertJsonValidationErrors('vat_amount');
    }

    private function client(array $extra = []): DedicatedClient
    {
        return DedicatedClient::findOrFail($this->postJson(self::API.'/accounts/dedicated/clients', $extra + ['name' => 'ABC Garments', 'bin' => '000123456-0101', 'vat_rate' => 5, 'vat_included' => false,
            'ait_rate' => 10, 'due_days' => 15, 'links' => [['name' => 'Internet Link', 'mbps' => 100, 'rate' => 300, 'start_date' => '2026-01-01'],
                ['name' => 'Public IP', 'rate' => 1500, 'start_date' => '2026-11-16']]])->assertCreated()->json('data.id'));
    }

    public function test_dedicated_monthly_invoice_prorates_vat_ait_and_fifo(): void
    {
        $client = $this->client(['opening_due' => 2000]);
        $this->assertSame([2000.0, 2000.0], [$client->balance, $this->bal('opening_equity')]);
        $preview = $this->getJson(self::API.'/accounts/dedicated/preview?month=2026-11')->assertOk()->json('data');
        $this->assertEquals([30000, 750, 30750, false], [$preview[0]['items'][0]['amount'], $preview[0]['items'][1]['amount'], $preview[0]['amount'], $preview[0]['done']]);

        $this->postJson(self::API.'/accounts/dedicated/generate', ['month' => '2026-11', 'client_ids' => [$client->id]])->assertOk()->assertJsonPath('data.created', 1);
        $this->postJson(self::API.'/accounts/dedicated/generate', ['month' => '2026-11', 'client_ids' => [$client->id]])->assertOk()->assertJsonPath('data.created', 0);
        $this->postJson(self::API.'/accounts/dedicated/generate', ['month' => '2027-01', 'client_ids' => [$client->id]])->assertStatus(422);
        $this->artisan('accounts:monthly')->assertSuccessful();
        $invoice = DedicatedInvoice::where('generated_by', 'month')->sole();
        $this->assertSame([30750.0, 1537.5, 32287.5, '2026-11-30', '2026-12-15'], [$invoice->subtotal, $invoice->vat, $invoice->total, $invoice->issue_date->toDateString(), $invoice->due_date->toDateString()]);
        $this->assertSame([30750.0, 1537.5, 34287.5], [$this->bal('dedicated_income'), $this->bal('vat_payable'), $this->bal('dedicated_receivable')]);
        $this->assertBooksMatch();

        // উৎসে কর কেটে টাকা: পুরোনো বকেয়া আগে (আগের বকেয়ার তারিখ আজ, তাই নভেম্বরের বিল আগে)
        $paid = $this->postJson(self::API."/accounts/dedicated/clients/{$client->id}/payments", ['amount' => 29000, 'ait' => 3287.5, 'date' => today()->toDateString(), 'method' => 'bank', 'reference' => 'CHQ-9'])
            ->assertCreated()->assertJsonPath('data.balance', 2000)->json('data.id');
        $this->assertSame([3287.5, 29000.0], [$this->bal('ait'), $this->cash($this->money('bank'))]);

        // মূসক-৯.১ সারাংশ (নভেম্বরের সরবরাহ) ও উৎসে কাটা করের তালিকা
        $vat91 = $this->getJson(self::API.'/accounts/reports/vat91?from=2026-11-01&to=2026-11-30')->assertOk()->json('data');
        $this->assertEquals([30750, 1537.5, 0, 1537.5], array_values($vat91['summary']));
        $dedicatedRow = collect($vat91['rows'])->firstWhere('name', 'ডেডিকেটেড ব্যান্ডউইথের বিল');
        $this->assertEquals([30750, 1537.5], [$dedicatedRow['value'], $dedicatedRow['vat']]);
        $ait = $this->getJson(self::API.'/accounts/reports/ait')->assertOk()->json('data');
        $this->assertCount(1, $ait['rows']);
        $this->assertEquals([29000, 3287.5, 32287.5], [$ait['rows'][0]['amount'], $ait['rows'][0]['ait'], $ait['rows'][0]['total']]);
        $this->assertEquals([0, 3287.5, 3287.5], array_values($ait['summary']));
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->postJson(self::API."/accounts/dedicated/invoices/{$invoice->id}/cancel", ['reason' => 'x'])->assertStatus(409);
        $this->assertBooksMatch();

        // চালান: BIN ছাড়া হয় না, নম্বর একবারই
        $this->postJson(self::API."/accounts/dedicated/invoices/{$invoice->id}/challan")->assertStatus(409);
        Setting::put('company', 'bin', '009988776-0202');
        $this->postJson(self::API."/accounts/dedicated/invoices/{$invoice->id}/challan")->assertOk()->assertJsonPath('data.challan_no', '2627-00001')->assertJsonPath('data.seller.bin', '009988776-0202');
        $this->postJson(self::API."/accounts/dedicated/invoices/{$invoice->id}/challan")->assertOk()->assertJsonPath('data.challan_no', '2627-00001');

        $this->postJson(self::API."/accounts/dedicated/payments/{$paid}/void", ['reason' => 'চেক ফেরত'])->assertOk();
        $this->assertSame(['unpaid', 34287.5], [$invoice->refresh()->status, $client->refresh()->balance]);
        $this->postJson(self::API."/accounts/dedicated/invoices/{$invoice->id}/cancel", ['reason' => 'রেট ভুল'])->assertOk();
        $this->assertSame([2000.0, 0.0], [$client->refresh()->balance, $this->bal('dedicated_income')]);
        $this->artisan('accounts:monthly')->assertSuccessful();
        $this->assertSame(2, DedicatedInvoice::count()); // বাতিল করা মাস নিজে থেকে আর হয় না
        $this->assertBooksMatch();
        $this->getJson(self::API."/accounts/dedicated/clients/{$client->id}/statement?from=2026-11-01&to=2026-12-31")->assertOk()->assertJsonPath('data.closing', 2000)->assertJsonCount(5, 'data.rows');
    }

    public function test_dedicated_vat_included_rate_manual_invoice_and_link_rules(): void
    {
        $client = $this->client(['vat_included' => true, 'links' => [['name' => 'Link', 'mbps' => 33, 'rate' => 315, 'start_date' => '2026-01-01', 'end_date' => '2026-11-10']]]);
        $this->artisan('accounts:monthly')->assertSuccessful();
        $invoice = DedicatedInvoice::with('items')->sole();
        $this->assertSame(3465.0, $invoice->total); // 33 × 315 × 10/30, VAT ভেতরে
        $this->assertSame([3300.0, 165.0, 3300.0, 300.0], [$invoice->subtotal, $invoice->vat, $invoice->items[0]->amount, $invoice->items[0]->rate]);
        $this->postJson(self::API."/accounts/dedicated/clients/{$client->id}/invoices", ['items' => [['description' => 'রাউটার', 'amount' => 1000.01], ['description' => 'সংযোগ', 'amount' => 333.33]], 'discount' => 33.34])->assertCreated();
        $manual = DedicatedInvoice::with('items')->where('generated_by', 'manual')->sole();
        $this->assertSame(1300.0, $manual->total);
        $this->assertSame($manual->subtotal, round($manual->items->sum('amount'), 2));
        $this->assertSame($manual->total, round($manual->subtotal - $manual->discount + $manual->vat, 2));
        $this->assertBooksMatch();
        $link = $client->links()->first()->id;
        $this->deleteJson(self::API."/accounts/dedicated/clients/{$client->id}/links/{$link}")->assertStatus(409);
        $new = $this->postJson(self::API."/accounts/dedicated/clients/{$client->id}/links", ['name' => 'নতুন', 'mbps' => 50, 'rate' => 300, 'start_date' => '2026-11-11'])->assertCreated()->json('data.id');
        $this->deleteJson(self::API."/accounts/dedicated/clients/{$client->id}/links/{$new}")->assertOk();
    }

    // ── শেষ হিসাব ─────────────────────────────────────

    public function test_leaving_customer_settlement_and_advance_refund(): void
    {
        $c = $this->customer();
        $this->postJson(self::API."/customers/{$c->id}/payments", ['amount' => 1500, 'method' => 'cash'])->assertCreated();
        $this->assertSame(-500.0, $c->refresh()->balance);
        $this->getJson(self::API."/customers/{$c->id}/settlement")->assertOk()->assertJsonPath('data.advance', 500)->assertJsonPath('data.refundable', 500)->assertJsonPath('data.net', -500);
        $cash = $this->money('cash')->id;
        $this->postJson(self::API."/customers/{$c->id}/refund", ['amount' => 600, 'money_account_id' => $cash])->assertStatus(409);
        $this->assertSame(0, Voucher::count());
        $voucher = $this->postJson(self::API."/customers/{$c->id}/refund", ['amount' => 500, 'money_account_id' => $cash, 'note' => 'লাইন ছেড়েছেন'])->assertCreated()->json('data.id');
        $this->assertSame([0.0, 1000.0], [$c->refresh()->balance, $this->cash($this->money('cash'))]);
        $this->assertSame(0.0, (float) Payment::sum('unallocated'));
        $this->postJson(self::API."/accounts/vouchers/{$voucher}/cancel", ['reason' => 'x'])->assertStatus(409);
        $this->assertBooksMatch();
        $this->getJson(self::API."/customers/{$c->id}/statement?from=2026-12-01&to=2026-12-31")->assertOk()->assertJsonPath('data.rows.2.type', 'cash_refund')->assertJsonPath('data.closing', 0);

        // এর পরে বিল হলে ফেরত দেওয়া টাকা দিয়ে শোধ হয় না
        app(BillingService::class)->manualInvoice($c, [['জরিমানা', 100.0, 'other']], today());
        $this->assertSame(100.0, $c->refresh()->balance);
        $this->assertBooksMatch();
        $this->actingAsRole('support');
        $this->postJson(self::API."/customers/{$c->id}/refund", ['amount' => 1, 'money_account_id' => $cash])->assertForbidden();
    }

    // ── রিপোর্ট ও অনুমতি ─────────────────────────────────────

    public function test_reports_are_consistent_and_exportable(): void
    {
        $this->stocked();
        $c = $this->customer();
        $this->postJson(self::API."/customers/{$c->id}/payments", ['amount' => 1000, 'method' => 'cash'])->assertCreated();
        $rent = Account::where('name', 'অফিস ভাড়া')->value('id');
        $this->postJson(self::API.'/accounts/vouchers', ['type' => 'expense', 'amount' => 300, 'account_id' => $rent, 'money_account_id' => $this->money('cash')->id, 'date' => today()->toDateString()])->assertCreated();
        $this->postJson(self::API.'/accounts/vouchers', ['type' => 'transfer', 'amount' => 200, 'money_account_id' => $this->money('cash')->id, 'to_money_account_id' => $this->money('bank')->id, 'date' => today()->toDateString()])->assertCreated();

        $pl = $this->getJson(self::API.'/accounts/reports/pl')->assertOk()->json('data.summary');
        $this->assertEquals([1000, 300, 700], [$pl['income'], $pl['expense'], $pl['profit']]);
        $flow = $this->getJson(self::API.'/accounts/reports/cashflow')->assertOk()->json('data');
        $this->assertEquals([0, 1200, 500, 700], [$flow['summary']['opening'], $flow['summary']['in'], $flow['summary']['out'], $flow['summary']['closing']]);
        $this->assertContains(['account_id' => Account::where('system_key', 'receivable')->value('id'), 'name' => 'কাস্টমারের কাছে পাওনা', 'in' => 1000], $flow['rows']); // সরানো টাকা এখানে নেই
        $ledger = $this->getJson(self::API.'/accounts/reports/ledger?account_id='.$this->money('cash')->account_id)->assertOk()->json('data');
        $this->assertEquals([500, 1000, 500], [$ledger['summary']['closing'], $ledger['totals']['debit'], $ledger['totals']['credit']]);
        $months = $this->getJson(self::API.'/accounts/reports/months')->assertOk()->assertJsonCount(12, 'data.rows')->json('data.rows.11');
        $this->assertEquals(['2026-12', 1000, 300, 700], array_values($months));
        $this->getJson(self::API.'/accounts/reports/vat')->assertOk()->assertJsonPath('data.summary.closing', 0);
        foreach (AccountReports::KEYS as $key) {
            $this->getJson(self::API."/accounts/reports/{$key}")->assertOk()->assertJsonPath('data.key', $key);
        }
        $this->get(self::API.'/accounts/reports/balance/export')->assertOk()->assertDownload();
        $this->get(self::API.'/accounts/reports/daybook/export')->assertOk()->assertDownload();
        $this->getJson(self::API.'/accounts/journal?filter[search]=ভাড়া')->assertOk();
        $this->assertBooksMatch();
    }

    public function test_permissions(): void
    {
        $this->actingAsRole('manager'); // দেখে, বদলায় না
        $this->getJson(self::API.'/accounts/summary')->assertOk();
        $this->postJson(self::API.'/accounts/vouchers', [])->assertForbidden();
        $this->actingAsRole('support');
        $this->getJson(self::API.'/accounts/summary')->assertForbidden();
        $this->getJson(self::API.'/money-accounts')->assertOk();
        $this->actingAsRole('collector', ['branch_id' => $this->branch->id]);
        $this->getJson(self::API.'/money-accounts')->assertForbidden();
    }

    /** ONU ২টা (৳১৫০০) + ক্যাবল ৫০০ মিটার (৳১০); সাপ্লায়ারের শুরুর পাওনা ৫০০০ */
    private function stocked(): array
    {
        $cable = $this->postJson(self::API.'/inventory/products', ['name' => 'Drop cable', 'unit' => 'meter', 'track_serial' => false, 'sale_price' => 20])->assertCreated()->json('data.id');
        $onu = $this->postJson(self::API.'/inventory/products', ['name' => 'XPON ONU', 'unit' => 'pcs', 'track_serial' => true, 'device_type' => 'onu', 'sale_price' => 2000])->assertCreated()->json('data.id');
        $store = $this->postJson(self::API.'/inventory/warehouses', ['name' => 'মূল গুদাম', 'branch_id' => $this->branch->id])->assertCreated()->json('data.id');
        $vendor = $this->postJson(self::API.'/inventory/vendors', ['name' => 'Fiber House', 'type' => 'equipment', 'opening_balance' => 5000])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/inventory/purchases', ['vendor_id' => $vendor, 'warehouse_id' => $store, 'date' => today()->toDateString(), 'receive_now' => true, 'items' => [
            ['product_id' => $onu, 'quantity' => 2, 'unit_price' => 1500, 'serials' => [['serial' => 'ONU-A1'], ['serial' => 'ONU-A2']]], ['product_id' => $cable, 'quantity' => 500, 'unit_price' => 10]]])->assertCreated();

        return [Product::find($cable), Product::find($onu), Warehouse::find($store), Vendor::find($vendor)];
    }
}
