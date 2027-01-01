<?php

namespace Tests\Feature;

use App\Modules\Billing\Models\CustomerTransaction;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\Xlsx;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerDocument;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Notification\Models\Alert;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** ফেজ ২: প্যাকেজ, কাস্টমার, KYC, বিল, পেমেন্ট, লেজার, Excel */
class CustomerBillingTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private const JSON = ['Accept' => 'application/json'];

    private Branch $branch;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $this->package = Package::create(['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000,
            'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        $this->actingAsRole('admin');
    }

    private function actingAsRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function customerPayload(array $override = []): array
    {
        return $override + ['name' => 'রহিম উদ্দিন', 'mobile' => '01711111111', 'address' => 'উত্তরা, ঢাকা', 'branch_id' => $this->branch->id];
    }

    private function customer(array $override = []): Customer
    {
        return Customer::findOrFail($this->postJson(self::API.'/customers', $this->customerPayload($override))->assertCreated()->json('data.id'));
    }

    private function servicePayload(array $override = []): array
    {
        return $override + [
            'package_id' => $this->package->id, 'username' => 'user'.random_int(1, 999999999), 'password' => 'pppsecret',
            'start_date' => today()->toDateString(), 'first_bill' => 'full',
        ];
    }

    private function service(Customer $customer, array $override = []): CustomerService
    {
        return CustomerService::findOrFail($this->postJson(self::API."/customers/{$customer->id}/services", $this->servicePayload($override))->assertCreated()->json('data.id'));
    }

    private function pay(Customer $customer, float $amount, array $extra = []): Payment
    {
        return Payment::findOrFail($this->postJson(self::API."/customers/{$customer->id}/payments", $extra + ['amount' => $amount, 'method' => 'cash'])->assertCreated()->json('data.id'));
    }

    /** লেজার, বিল, পেমেন্ট আর কাস্টমারের ব্যালেন্স একে অন্যের সাথে মেলে কি না */
    private function assertBooksBalance(Customer $customer): void
    {
        $customer->refresh();
        $running = 0.0;
        foreach (CustomerTransaction::where('customer_id', $customer->id)->orderBy('id')->get() as $row) {
            $running = round($running + $row->debit - $row->credit, 2);
            $this->assertEquals($running, $row->balance_after);
        }
        $this->assertEquals($running, $customer->balance);
        $due = (float) Invoice::where('customer_id', $customer->id)->sum('due');
        $advance = (float) Payment::where('customer_id', $customer->id)->sum('unallocated');
        $this->assertEquals($customer->balance, round($due - $advance, 2));
        $received = (float) Payment::where('customer_id', $customer->id)->where('status', 'verified')->sum('amount');
        $this->assertEquals(round($received - $advance, 2), round((float) Invoice::where('customer_id', $customer->id)->sum('paid'), 2));
    }

    // ── অনুমতি ও ব্রাঞ্চ ────────────────────────────────────

    public function test_permissions(): void
    {
        $customer = $this->customer();
        $this->actingAsRole('support');
        $this->getJson(self::API.'/customers')->assertOk();
        $this->postJson(self::API."/customers/{$customer->id}/payments", ['amount' => 10, 'method' => 'cash'])->assertForbidden();
        $this->getJson(self::API."/customers/{$customer->id}/nid")->assertForbidden();
        $this->postJson(self::API.'/packages', [])->assertForbidden();

        $this->actingAsRole('accountant');
        $this->postJson(self::API.'/customers', $this->customerPayload())->assertForbidden();
        $this->pay($customer, 10);

        $this->actingAsRole('technician');
        $this->getJson(self::API.'/customers')->assertForbidden();
    }

    public function test_branch_user_sees_only_own_branch(): void
    {
        $other = Branch::create(['code' => 'B2', 'name' => 'Branch 2']);
        $mine = $this->customer(['branch_id' => $other->id]);
        $theirs = $this->customer();
        $service = $this->service($theirs);
        $payment = $this->pay($theirs, 100);

        $this->actingAsRole('manager', ['branch_id' => $other->id]);
        $this->assertSame([$mine->id], array_column($this->getJson(self::API.'/customers')->assertOk()->json('data'), 'id'));
        $this->getJson(self::API."/customers/{$theirs->id}")->assertNotFound();
        $this->getJson(self::API."/services/{$service->id}/password")->assertNotFound();
        $this->getJson(self::API."/billing/payments/{$payment->id}")->assertNotFound();
        $this->postJson(self::API."/billing/payments/{$payment->id}/void", ['reason' => 'x'])->assertNotFound();
        $this->getJson(self::API.'/billing/invoices')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::API."/customers/{$theirs->id}/ledger")->assertNotFound();
        // অন্য ব্রাঞ্চে কাস্টমার বানাতে চাইলেও নিজের ব্রাঞ্চেই হয়
        $this->assertSame($other->id, $this->customer(['branch_id' => $this->branch->id])->branch_id);
        $this->getJson(self::API.'/dashboard')->assertOk()->assertJsonPath('data.billing.today', 0);
    }

    // ── প্যাকেজ ────────────────────────────────────────────

    public function test_package_rules(): void
    {
        $base = ['name' => 'Night', 'connection_type' => 'pppoe', 'download_kbps' => 10240, 'upload_kbps' => 10240, 'price' => 500, 'validity' => 1, 'validity_unit' => 'month'];
        $id = $this->postJson(self::API.'/packages', $base)->assertCreated()->json('data.id');
        $this->postJson(self::API.'/packages', $base)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson(self::API.'/packages', ['name' => 'H1', 'validity_unit' => 'hour'] + $base)->assertUnprocessable();
        $this->postJson(self::API.'/packages', ['name' => 'H2', 'connection_type' => 'hotspot', 'validity_unit' => 'hour'] + $base)->assertCreated();
        $this->deleteJson(self::API."/packages/{$id}")->assertOk();

        $this->service($this->customer());
        $this->getJson(self::API.'/packages')->assertOk()->assertJsonFragment(['name' => 'Home 20', 'services_count' => 1]);
        $this->deleteJson(self::API."/packages/{$this->package->id}")->assertStatus(409);
    }

    // ── কাস্টমার ও KYC ──────────────────────────────────────

    public function test_customer_codes_and_mobile_normalisation(): void
    {
        $a = $this->customer(['mobile' => '+880 1711-111111']);
        $this->assertSame(str_pad((string) $a->id, 6, '0', STR_PAD_LEFT), $a->code);
        $this->assertSame('01711111111', $a->mobile);
        $taken = str_pad((string) ($a->id + 2), 6, '0', STR_PAD_LEFT);
        $this->customer(['code' => $taken]);
        $this->assertSame((string) ($a->id + 2 + 100000), $this->customer()->code); // কোড আগেই নেওয়া থাকলে
        $this->postJson(self::API.'/customers', $this->customerPayload(['code' => $a->code]))->assertUnprocessable();

        $zone = Zone::create(['branch_id' => Branch::create(['code' => 'X', 'name' => 'X'])->id, 'name' => 'Z']);
        $this->postJson(self::API.'/customers', $this->customerPayload(['zone_id' => $zone->id]))->assertUnprocessable()->assertJsonValidationErrors('zone_id');
    }

    public function test_nid_is_encrypted_searchable_and_audited(): void
    {
        $customer = $this->customer(['nid_number' => '1234567890']);
        $raw = DB::table('customers')->find($customer->id);
        $this->assertStringNotContainsString('1234567890', $raw->nid_number);
        $this->assertNotSame(hash('sha256', '1234567890'), $raw->nid_hash);
        $this->assertStringNotContainsString($raw->nid_hash, AuditLog::all()->toJson());

        $response = $this->getJson(self::API."/customers/{$customer->id}")->assertOk()->assertJsonPath('data.nid_masked', '••••••7890');
        $this->assertStringNotContainsString('1234567890', $response->getContent());
        $this->getJson(self::API.'/customers?filter[search]=1234567890')->assertJsonCount(1, 'data');
        $this->getJson(self::API."/customers/{$customer->id}/nid")->assertJsonPath('data.nid_number', '1234567890');
        $this->assertTrue(AuditLog::where('action', 'nid_viewed')->exists());

        $twin = $this->customer(['nid_number' => '1234567890']);
        $this->getJson(self::API."/customers/{$twin->id}")->assertJsonPath('data.nid_used_by.0.id', $customer->id);
    }

    public function test_kyc_documents(): void
    {
        Storage::fake('local');
        $customer = $this->customer(['nid_number' => '1234567890']);
        $url = self::API."/customers/{$customer->id}";
        $this->putJson("{$url}/kyc", ['kyc_status' => 'verified'])->assertStatus(409);

        $file = UploadedFile::fake()->image('nid.jpg', 50, 50);
        $plain = file_get_contents($file->getRealPath());
        $id = $this->post("{$url}/documents", ['type' => 'nid_front', 'file' => $file], self::JSON)->assertCreated()->json('data.id');
        $this->assertStringNotContainsString(substr($plain, 0, 20), Storage::disk('local')->get(CustomerDocument::find($id)->path));
        $this->assertSame($plain, $this->get(self::API."/documents/{$id}")->assertOk()->getContent());
        $this->assertTrue(AuditLog::where('action', 'document_viewed')->exists());
        // fake() ফাইল MIME নাম দেখে বলে, তাই আসল ফাইল
        $path = tempnam(sys_get_temp_dir(), 'kyc');
        file_put_contents($path, '<?php echo 1;');
        $script = new UploadedFile($path, 'x.jpg', 'image/jpeg', null, true);
        $this->post("{$url}/documents", ['type' => 'other', 'file' => $script], self::JSON)->assertUnprocessable();
        @unlink($path);

        $this->putJson("{$url}/kyc", ['kyc_status' => 'verified'])->assertOk()->assertJsonPath('data.kyc_status', 'verified');
        $this->deleteJson(self::API."/documents/{$id}")->assertStatus(409);
        $this->putJson($url, $this->customerPayload(['nid_number' => '9999999999']))->assertOk()->assertJsonPath('data.kyc_status', 'pending');
    }

    public function test_updating_customer_without_nid_keeps_it(): void
    {
        $customer = $this->customer(['nid_number' => '1234567890']);
        $this->putJson(self::API."/customers/{$customer->id}", $this->customerPayload(['name' => 'নতুন নাম']))->assertOk();
        $this->assertSame('1234567890', $customer->refresh()->nid_number);
        $this->assertSame('নতুন নাম', $customer->name);
    }

    public function test_customer_summary_notes_and_activity(): void
    {
        $c = $this->customer();
        $this->customer(['mobile' => '01711111112'])->update(['status' => 'free']);
        $this->getJson(self::API.'/customers/summary')->assertOk()->assertJsonPath('data.by_status.free', 1)->assertJsonPath('data.kyc_pending', 2);
        $service = $this->postJson(self::API."/customers/{$c->id}/services", $this->servicePayload())->assertCreated()->json('data.id');
        $this->getJson(self::API.'/customers/summary')->assertJsonPath('data.by_status', ['active' => 1, 'free' => 1]);

        // নোট: নতুনটা উপরে, পুরোনোটা থাকে
        $url = self::API."/customers/{$c->id}/notes";
        $this->postJson($url, ['note' => ''])->assertStatus(422);
        $this->postJson($url, ['note' => 'প্রথম কথা'])->assertOk();
        $this->postJson($url, ['note' => 'দ্বিতীয় কথা'])->assertOk();
        $notes = $c->fresh()->notes;
        $this->assertStringStartsWith('দ্বিতীয় কথা', $notes);
        $this->assertStringContainsString('প্রথম কথা', $notes);
        $this->postJson($url, ['note' => str_repeat('ক', 500)])->assertOk();
        $c->fresh()->update(['notes' => str_repeat('ক', 1900)]);
        $this->postJson($url, ['note' => str_repeat('খ', 200)])->assertStatus(422);
        $this->assertStringNotContainsString('খ', $c->fresh()->notes);

        // ইতিহাস: কাস্টমার, কানেকশন ও পেমেন্ট; পাসওয়ার্ড আসে না; কে করেছে আসে
        $other = $this->customer(['mobile' => '01711111113', 'name' => 'অন্য কেউ']);
        $this->postJson(self::API."/customers/{$c->id}/payments", ['amount' => 100, 'method' => 'cash', 'paid_at' => today()->toDateString()])->assertCreated();
        $log = $this->getJson(self::API."/customers/{$c->id}/activity?per_page=100")->assertOk();
        $types = collect($log->json('data'))->pluck('type')->unique()->sort()->values()->all();
        $this->assertSame(['customer', 'payment', 'service'], $types);
        $this->assertNotNull($log->json('data.0.user'));
        $this->assertStringNotContainsString('pppsecret', $log->getContent());
        $this->assertStringNotContainsString('অন্য কেউ', $log->getContent());
        $this->assertStringContainsString('Home 20', $log->getContent()); // প্যাকেজের আইডি নয়, নাম

        // বিল দেখার অনুমতি না থাকলে বিল ও টাকার ঘর নেই; অন্য ব্রাঞ্চের কাস্টমার নেই
        $user = $this->actingAsRole('technician');
        if ($user->can('customers.view') && ! $user->can('billing.view')) {
            $log = $this->getJson(self::API."/customers/{$c->id}/activity?per_page=100")->assertOk();
            $this->assertNotContains('payment', array_column($log->json('data'), 'type'));
        }
        $this->actingAsRole('manager', ['branch_id' => Branch::create(['code' => 'B2', 'name' => 'Two'])->id]);
        $this->getJson(self::API."/customers/{$other->id}/activity")->assertNotFound();
        $this->getJson(self::API.'/customers/summary')->assertJsonPath('data.kyc_pending', 0);
        $this->postJson($url, ['note' => 'x'])->assertNotFound();
    }

    public function test_delete_only_without_accounts(): void
    {
        $customer = $this->customer(['code' => 'DEL1']);
        $this->deleteJson(self::API."/customers/{$customer->id}")->assertOk();
        $again = $this->customer(['code' => 'DEL1']);
        $this->pay($again, 5);
        $this->deleteJson(self::API."/customers/{$again->id}")->assertStatus(409);
    }

    // ── কানেকশন ও প্রথম বিল ─────────────────────────────────

    public function test_first_bill_then_payment_extends_expiry(): void
    {
        $customer = $this->customer();
        $service = $this->service($customer, ['otc' => 500, 'discount' => 100]);
        $this->assertNotSame('pppsecret', DB::table('customer_services')->value('password'));
        $this->assertSame('active', $customer->refresh()->status);

        $invoice = Invoice::sole();
        $this->assertEquals([1500, 100, 1400], [$invoice->subtotal, $invoice->discount, $invoice->total]);
        $this->assertSame(['2026-12-10', '2027-01-09'], [$invoice->period_start->toDateString(), $invoice->period_end->toDateString()]);
        $this->assertSame('2026-12-17', $service->expiry_at->toDateString()); // প্রথম বিল দেওয়ার ৭ দিন

        $this->pay($customer, 400);
        $this->assertSame('partial', $invoice->refresh()->status);
        $this->assertSame('2026-12-17', $service->refresh()->expiry_at->toDateString());
        $this->pay($customer, 1000);
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->assertSame('2027-01-09 23:59:59', $service->refresh()->expiry_at->toDateTimeString());
        $this->assertBooksBalance($customer);
    }

    public function test_prorated_first_bill(): void
    {
        $customer = $this->customer();
        $this->postJson(self::API."/customers/{$customer->id}/services", $this->servicePayload(['first_bill' => 'prorated']))->assertUnprocessable()->assertJsonValidationErrors('billing_day');
        $service = $this->service($customer, ['first_bill' => 'prorated', 'billing_day' => 1]);
        $invoice = Invoice::sole();
        $this->assertSame('2026-12-31', $invoice->period_end->toDateString());
        $this->assertEquals(round(1000 * 22 / 31, 2), $invoice->total);
        $this->pay($customer, $invoice->total);

        $this->travelTo(Carbon::parse('2026-12-27 00:10:00'));
        $this->artisan('billing:run')->assertSuccessful();
        $next = Invoice::latest('id')->first();
        $this->assertSame(['2027-01-01', '2027-01-31'], [$next->period_start->toDateString(), $next->period_end->toDateString()]);
        $this->assertEquals(1000, $next->total);
        $this->assertSame('2026-12-31', $service->refresh()->expiry_at->toDateString());
    }

    public function test_one_failing_customer_does_not_stop_billing_for_the_rest(): void
    {
        $bad = $this->customer();
        $good = $this->customer(['name' => 'করিম', 'mobile' => '01722222222']);
        foreach ([$bad, $good] as $c) {
            $this->service($c, ['first_bill' => 'none', 'expiry_date' => '2026-12-12']);
        }
        $broken = true;
        Invoice::creating(function (Invoice $i) use ($bad, &$broken) {
            throw_if($broken && $i->customer_id === $bad->id, new \RuntimeException('খারাপ তথ্য'));
        });
        $this->artisan('billing:run')->assertSuccessful();
        $this->assertSame([$good->id], Invoice::pluck('customer_id')->all());
        $alert = Alert::where('key', 'billing:run')->sole();
        $this->assertSame('critical', $alert->severity);
        $this->assertStringContainsString($bad->code, $alert->message);

        $broken = false; // ঠিক হলে পরের বারে তার বিল হয়, সতর্কতাও সরে যায়
        $this->artisan('billing:run')->assertSuccessful();
        $this->assertSame(2, Invoice::count());
        $this->assertSame('resolved', $alert->refresh()->status);
    }

    public function test_fixed_billing_day_at_month_end(): void
    {
        $this->travelTo(Carbon::parse('2027-01-31 10:00:00'));
        $this->service($this->customer(), ['billing_day' => 28]);
        $this->assertSame('2027-02-27', Invoice::sole()->period_end->toDateString());
    }

    public function test_service_validation(): void
    {
        $customer = $this->customer();
        $url = self::API."/customers/{$customer->id}/services";
        $this->postJson($url, $this->servicePayload(['username' => 'ফাঁকা নয়']))->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->postJson($url, $this->servicePayload(['first_bill' => 'none']))->assertUnprocessable()->assertJsonValidationErrors('expiry_date');
        $this->postJson($url, $this->servicePayload(['discount' => 1001]))->assertUnprocessable()->assertJsonValidationErrors('discount');
        $service = $this->service($customer, ['username' => 'rahim', 'mac_address' => 'aa-bb-cc-dd-ee-ff']);
        $this->assertSame('AA:BB:CC:DD:EE:FF', $service->mac_address);
        $this->postJson($url, $this->servicePayload(['username' => 'rahim']))->assertUnprocessable();

        $this->putJson(self::API."/services/{$service->id}", ['package_id' => $this->package->id, 'username' => 'rahim', 'password' => ''])->assertOk();
        $this->getJson(self::API."/services/{$service->id}/password")->assertJsonPath('data.password', 'pppsecret');
    }

    // ── মাসিক চক্র ──────────────────────────────────────────

    public function test_monthly_cycle_invoice_suspend_and_reactivate(): void
    {
        $customer = $this->customer();
        $service = $this->service($customer, ['first_bill' => 'none', 'expiry_date' => '2026-12-20', 'grace_days' => 2]);
        $this->assertSame(0, Invoice::count());

        $this->artisan('billing:run');
        $this->assertSame(0, Invoice::count()); // এখনো ৫ দিনের বেশি বাকি

        $this->travelTo(Carbon::parse('2026-12-15 09:00:00'));
        $this->artisan('billing:run');
        $this->artisan('billing:run'); // দুবার চললেও একটাই বিল
        $invoice = Invoice::sole();
        $this->assertSame(['2026-12-21', '2027-01-20', '2026-12-20'],
            [$invoice->period_start->toDateString(), $invoice->period_end->toDateString(), $invoice->due_date->toDateString()]);

        $this->travelTo(Carbon::parse('2026-12-22 12:00:00')); // grace চলছে
        $this->artisan('billing:run');
        $this->assertSame('active', $service->refresh()->status);

        $this->travelTo(Carbon::parse('2026-12-23 00:30:00'));
        $this->artisan('billing:run');
        $this->assertSame(['suspended', 'due'], [$service->refresh()->status, $service->suspend_reason]);
        $this->assertSame('suspended', $customer->refresh()->status);
        $this->artisan('billing:run');
        $this->assertSame(1, Invoice::count()); // বন্ধ থাকলে নতুন বিল নয়

        $this->travelTo(Carbon::parse('2026-12-30 12:00:00'));
        $this->pay($customer, 1000);
        $service->refresh();
        $this->assertSame(['active', '2027-01-29'], [$service->status, $service->expiry_at->toDateString()]); // আজ থেকে এক মাস
        $this->assertSame('active', $customer->refresh()->status);
        $this->assertBooksBalance($customer);
    }

    public function test_renew_from_expiry_setting(): void
    {
        Setting::put('billing', 'renew_from', 'expiry');
        $customer = $this->customer();
        $service = $this->service($customer, ['first_bill' => 'none', 'expiry_date' => '2026-12-12']);
        $this->artisan('billing:run');
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00'));
        $this->artisan('billing:run');
        $this->assertSame('suspended', $service->refresh()->status);
        $this->pay($customer, 1000);
        $this->assertSame('2027-01-12', $service->refresh()->expiry_at->toDateString());
    }

    public function test_advance_is_used_automatically(): void
    {
        $customer = $this->customer();
        $service = $this->service($customer, ['first_bill' => 'none', 'expiry_date' => '2026-12-12']);
        $this->pay($customer, 2500);
        $this->assertEquals(-2500, $customer->refresh()->balance);
        $this->artisan('billing:run');
        $this->assertSame('paid', Invoice::sole()->status);
        $this->assertSame('2027-01-12', $service->refresh()->expiry_at->toDateString());
        $this->assertEquals(-1500, $customer->refresh()->balance);
        $this->assertBooksBalance($customer);
    }

    public function test_free_and_left_customers_are_not_billed(): void
    {
        $customer = $this->customer();
        $service = $this->service($customer, ['first_bill' => 'none', 'expiry_date' => '2026-12-11']);
        $url = self::API."/customers/{$customer->id}/status";
        $this->putJson($url, ['status' => 'free'])->assertOk()->assertJsonPath('data.status', 'free');
        $this->travelTo(Carbon::parse('2027-02-01'));
        $this->artisan('billing:run');
        $this->assertSame(0, Invoice::count());
        $this->assertSame('active', $service->refresh()->status);

        $this->putJson($url, ['status' => 'left'])->assertOk();
        $this->assertSame('disabled', $service->refresh()->status);
        $this->artisan('billing:run');
        $this->assertSame(0, Invoice::count());

        $this->putJson($url, ['status' => 'active'])->assertOk()->assertJsonPath('data.status', 'active');
        $this->artisan('billing:run');
        $this->assertSame(1, Invoice::count());
    }

    public function test_manual_suspension_is_not_lifted_by_payment(): void
    {
        $customer = $this->customer();
        $service = $this->service($customer);
        $this->putJson(self::API."/services/{$service->id}/status", ['status' => 'suspended'])->assertOk();
        $this->pay($customer, 1000);
        $this->assertSame(['suspended', 'manual'], [$service->refresh()->status, $service->suspend_reason]);
        $this->assertSame('2027-01-09', $service->expiry_at->toDateString());
        $this->putJson(self::API."/services/{$service->id}/status", ['status' => 'active'])->assertOk();

        $this->putJson(self::API."/services/{$service->id}/expiry", ['expiry_date' => '2027-02-15'])->assertOk();
        $this->assertSame('2027-02-15', $service->refresh()->expiry_at->toDateString());
    }

    // ── পেমেন্ট, বাতিল, ছাড় ─────────────────────────────────

    public function test_payment_covers_oldest_first_and_void_reverses_everything(): void
    {
        $customer = $this->customer();
        $service = $this->service($customer);
        $this->postJson(self::API."/customers/{$customer->id}/invoices", [
            'items' => [['description' => 'ONU', 'amount' => 1500, 'item_type' => 'other']], 'due_date' => '2026-12-30',
        ])->assertCreated();
        $payment = $this->pay($customer, 1200);
        [$first, $second] = Invoice::orderBy('id')->get();
        $this->assertSame(['paid', 'partial'], [$first->status, $second->status]);
        $this->assertEquals(200, $second->paid);
        $this->assertEquals(1300, $customer->refresh()->balance);

        $invoices = self::API.'/billing/invoices';
        $this->postJson("{$invoices}/{$second->id}/cancel", ['reason' => 'ভুল'])->assertStatus(409);
        $this->postJson(self::API."/billing/payments/{$payment->id}/void", ['reason' => 'ভুল কাস্টমার'])->assertOk();
        $this->postJson(self::API."/billing/payments/{$payment->id}/void", ['reason' => 'আবার'])->assertStatus(409);
        $this->assertSame(['unpaid', 'unpaid'], [$first->refresh()->status, $second->refresh()->status]);
        $this->assertSame('2026-12-17', $service->refresh()->expiry_at->toDateString());
        $this->assertEquals(2500, $customer->refresh()->balance);

        $this->postJson("{$invoices}/{$second->id}/cancel", ['reason' => 'ভুল'])->assertOk();
        $this->postJson("{$invoices}/{$first->id}/waive", ['amount' => 1001, 'reason' => 'x'])->assertStatus(409);
        $this->postJson("{$invoices}/{$first->id}/waive", ['amount' => 300, 'reason' => 'পুরোনো কাস্টমার'])->assertOk();
        $this->assertEquals(700, $customer->refresh()->balance);
        $this->pay($customer, 700);
        $this->assertSame('paid', $first->refresh()->status);
        $this->assertSame('2027-01-09', $service->refresh()->expiry_at->toDateString());
        $this->assertBooksBalance($customer);
        $this->getJson(self::API."/customers/{$customer->id}/ledger")->assertOk()->assertJsonPath('meta.total', 7);
    }

    public function test_full_waiver_settles_invoice_and_extends(): void
    {
        $customer = $this->customer();
        $service = $this->service($customer);
        $this->postJson(self::API.'/billing/invoices/'.Invoice::sole()->id.'/waive', ['amount' => 1000, 'reason' => 'উপহার'])->assertOk();
        $this->assertSame('paid', Invoice::sole()->status);
        $this->assertSame('2027-01-09', $service->refresh()->expiry_at->toDateString());
        $this->assertBooksBalance($customer);
    }

    public function test_duplicate_trxid_is_rejected(): void
    {
        $customer = $this->customer();
        $url = self::API."/customers/{$customer->id}/payments";
        $this->postJson($url, ['amount' => 10, 'method' => 'bkash'])->assertUnprocessable()->assertJsonValidationErrors('reference');
        $payment = $this->pay($customer, 10, ['method' => 'bkash', 'reference' => 'TRX1']);
        $this->postJson($url, ['amount' => 10, 'method' => 'bkash', 'reference' => 'TRX1'])->assertUnprocessable();
        $this->postJson(self::API."/billing/payments/{$payment->id}/void", ['reason' => 'ভুল'])->assertOk();
        $this->pay($customer, 10, ['method' => 'bkash', 'reference' => 'TRX1']);
        $this->postJson($url, ['amount' => 10, 'method' => 'cash', 'paid_at' => '2026-12-11'])->assertUnprocessable();
    }

    public function test_vat_and_settings(): void
    {
        $settings = $this->getJson(self::API.'/billing/settings')->assertOk()->json('data');
        $this->putJson(self::API.'/billing/settings', ['vat_percent' => 5, 'auto_suspend' => false] + $settings)->assertOk();
        $service = $this->service($this->customer(), ['discount' => 100]);
        $this->assertEquals([45, 945], [Invoice::sole()->vat, Invoice::sole()->total]);
        $this->travelTo(Carbon::parse('2027-03-01'));
        $this->artisan('billing:run');
        $this->assertSame('active', $service->refresh()->status);

        $this->actingAsRole('support');
        $this->putJson(self::API.'/billing/settings', $settings)->assertForbidden();
    }

    public function test_inclusive_vat_keeps_the_total_unchanged(): void
    {
        $settings = $this->getJson(self::API.'/billing/settings')->assertOk()->json('data');
        $this->putJson(self::API.'/billing/settings', ['vat_percent' => 15, 'vat_mode' => 'inclusive'] + $settings)->assertOk();
        $this->service($this->customer(), ['monthly_fee' => 1150]);
        $invoice = Invoice::sole();
        $this->assertEquals([1000, 150, 1150], [$invoice->subtotal, $invoice->vat, $invoice->total]);
        $this->assertEquals(1000, $invoice->items()->sum('amount'));

        $this->putJson(self::API.'/billing/settings', ['vat_mode' => 'nope'] + $settings)->assertUnprocessable()->assertJsonValidationErrors('vat_mode');
    }

    public function test_random_operations_keep_books_balanced(): void
    {
        mt_srand(7);
        $customer = $this->customer();
        $this->service($customer, ['monthly_fee' => 333.33]);
        $billing = app(BillingService::class);
        $open = fn () => Invoice::whereIn('status', Invoice::OPEN);
        for ($i = 0; $i < 60; $i++) {
            $this->travel(mt_rand(1, 9))->days();
            match (mt_rand(0, 5)) {
                0 => $billing->manualInvoice($customer, [['x', mt_rand(1, 99999) / 100, 'other']], today()),
                1, 2 => $billing->pay($customer, mt_rand(100, 70000) / 100, 'cash', null),
                3 => ($p = Payment::where('status', 'verified')->orderByDesc('id')->skip(mt_rand(0, 2))->first()) ? $billing->voidPayment($p, 'x', auth()->id()) : null,
                4 => ($inv = $open()->where('paid', 0)->first()) ? $billing->cancelInvoice($inv, 'x') : null,
                5 => ($inv = $open()->first()) ? $billing->waiveInvoice($inv, max(0.01, $inv->due / 3), 'x') : null,
            };
            $billing->runDaily();
            $this->assertBooksBalance($customer);
        }
        $this->assertGreaterThan(5, Invoice::count());
    }

    // ── তালিকা, ড্যাশবোর্ড, Excel ────────────────────────────

    public function test_lists_and_dashboard(): void
    {
        $customer = $this->customer(['name' => 'Karim']);
        $this->service($customer, ['username' => 'karim.home']);
        $this->customer(['name' => 'Other', 'mobile' => '01822222222']);
        $this->pay($customer, 300);

        $this->getJson(self::API.'/customers?filter[search]=karim.home')->assertJsonCount(1, 'data')->assertJsonPath('data.0.balance', 700);
        $this->getJson(self::API.'/customers?filter[due]=1&sort=-balance')->assertJsonCount(1, 'data');
        $this->getJson(self::API.'/customers?filter[status]=pending')->assertJsonCount(1, 'data');
        $this->getJson(self::API.'/customers?filter[expiring_days]=7')->assertJsonCount(1, 'data');
        $this->getJson(self::API.'/customers/options')->assertOk()->assertJsonPath('data.packages.0.name', 'Home 20');
        $this->getJson(self::API.'/billing/invoices?filter[search]=01711111111')->assertJsonCount(1, 'data');
        $this->getJson(self::API.'/billing/payments')->assertJsonPath('meta.amount', 300);
        $this->getJson(self::API.'/billing/collectors')->assertJsonCount(1, 'data');
        $this->getJson(self::API.'/billing/payments/'.Payment::sole()->id)->assertOk()->assertJsonPath('data.invoices.0.amount', 300);
        $this->getJson(self::API.'/billing/invoices/'.Invoice::sole()->id)->assertOk()->assertJsonPath('data.payments.0.amount', 300);

        $this->getJson(self::API.'/dashboard')->assertOk()
            ->assertJsonPath('data.billing.today', 300)->assertJsonPath('data.billing.due', 700)
            ->assertJsonPath('data.customers.by_status.active', 1)->assertJsonCount(6, 'data.billing.months')
            ->assertJsonPath('data.billing.months.5', ['month' => '2026-12', 'amount' => 300])
            ->assertJsonPath('data.billing.month_billed', 1000)->assertJsonPath('data.billing.month_billed_paid', 300)
            ->assertJsonPath('data.billing.invoice_status.partial.count', 1)
            ->assertJsonPath('data.billing.by_method.0', ['method' => 'cash', 'amount' => 300, 'count' => 1])
            ->assertJsonPath('data.recent_payments.0.amount', 300)->assertJsonPath('data.recent_payments.0.customer.name', 'Karim')
            ->assertJsonCount(1, 'data.expiring')->assertJsonPath('data.expiring.0.customer.name', 'Karim')
            ->assertJsonPath('data.areas.items.0.due', 700)
            ->assertJsonPath('data.areas.items.0.total', 2)->assertJsonPath('data.areas.items.0.linked', 0)
            ->assertJsonPath('data.customers.expiring_7_days', 1)->assertJsonPath('data.sms_live', false)->assertJsonPath('data.resellers.month', ['billed' => 0, 'paid' => 0])
            ->assertJsonPath('data.customers.kyc_pending', 2);
        $attention = collect($this->getJson(self::API.'/dashboard')->json('data.attention'))->pluck('count', 'key');
        $this->assertSame(['pending' => 1, 'kyc_pending' => 2], $attention->all());

        // বন্ধ হলে তারিখ থাকে, ফিরে এলে মুছে যায়
        $other = Customer::where('name', 'Other')->sole();
        $this->putJson(self::API."/customers/{$other->id}/status", ['status' => 'left'])->assertOk();
        $this->assertSame('2026-12-10', $other->fresh()->left_at->toDateString());
        $this->getJson(self::API.'/dashboard')->assertJsonPath('data.customers.left_this_month', 1);
        $this->putJson(self::API."/customers/{$other->id}/status", ['status' => 'active'])->assertOk();
        $this->assertNull($other->fresh()->left_at);

        // পুরোনো বকেয়া
        $this->travelTo(Carbon::parse('2027-02-20 10:00:00'));
        $old = collect($this->getJson(self::API.'/dashboard')->json('data.attention'))->firstWhere('key', 'old_due');
        $this->assertSame(1, $old['count']);

        // বিল দেখার অনুমতি ছাড়া টাকার তথ্য আসে না
        Role::findByName('support')->revokePermissionTo('billing.view');
        $this->actingAsRole('support');
        $this->getJson(self::API.'/dashboard')->assertOk()->assertJsonPath('data.billing', null)->assertJsonPath('data.recent_payments', null)
            ->assertJsonPath('data.areas.items.0.due', null);
        $this->getJson(self::API.'/audit-logs')->assertForbidden();
        $this->actingAsRole('admin');
        $this->getJson(self::API.'/audit-logs')->assertOk();
    }

    public function test_import_preview_commit_and_export(): void
    {
        $csv = "\u{FEFF}code,name,mobile,branch,zone,area,package,username,password,monthly_fee,expiry_date,due,status\n"
            ."C1,Rahim,1711111111,HQ,Uttara,S10,Home 20,rahim,pw1,900,46381,500,active\n"
            ."C2,Karim,01822222222,hq,Uttara,S10,home 20,karim,pw2,,2026-12-12,,active\n"
            ."C3,Bad,123,HQ,,,Nai,x1,pw,,kal,,active\n"
            ."C1,Dup,01711111111,HQ,,,Home 20,rahim,pw,,2026-12-12,,active\n"
            ."C5,Free,01711111115,HQ,,,Home 20,free1,pw,,,,free\n";
        $post = fn (bool $commit) => $this->post(self::API.'/customers/import',
            ['file' => UploadedFile::fake()->createWithContent('c.csv', $csv), 'commit' => $commit ? 1 : 0], self::JSON)->assertOk()->json('data');

        $preview = $post(false);
        $this->assertSame([5, 3, 2], [$preview['total'], $preview['imported'], $preview['failed']]);
        $this->assertSame([4, 5], array_column($preview['errors'], 'row'));
        foreach (['মোবাইল', 'প্যাকেজ "Nai"', 'তারিখ "kal"'] as $problem) { // এক সারির সব ভুল একসাথে
            $this->assertStringContainsString($problem, $preview['errors'][0]['message']);
        }
        $this->assertSame(0, Customer::count());

        $this->assertSame(3, $post(true)['imported']);
        $rahim = Customer::where('code', 'C1')->first();
        $this->assertEquals([500, 'active', '01711111111'], [$rahim->balance, $rahim->status, $rahim->mobile]);
        $service = $rahim->services()->sole();
        $this->assertSame(['rahim', 'pw1', '2026-12-25'], [$service->username, $service->password, $service->expiry_at->toDateString()]);
        $this->assertEquals(900, $service->fee());
        $this->assertSame('free', Customer::where('code', 'C5')->value('status'));
        $this->assertSame(1, Zone::where('name', 'Uttara')->count());
        $this->assertBooksBalance($rahim);

        $this->assertSame(0, $post(true)['imported']); // আবার দিলে দ্বিগুণ হয় না

        $file = $this->get(self::API.'/customers/export')->assertOk()->baseResponse->getFile()->getPathname();
        $this->assertGreaterThan(3000, filesize($file));
        $this->get(self::API.'/customers/import/template')->assertOk();
        $bad = UploadedFile::fake()->createWithContent('c.csv', "foo,bar\n1,2\n");
        $this->post(self::API.'/customers/import', ['file' => $bad, 'commit' => 0], self::JSON)->assertUnprocessable();
    }

    public function test_import_rejects_a_zip_bomb_but_takes_a_real_xlsx(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bomb').'.xlsx';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('xl/worksheets/sheet1.xml', str_repeat('a', 50_000_000));
        $zip->close();
        $res = $this->post(self::API.'/customers/import',
            ['file' => new UploadedFile($path, 'c.xlsx', null, null, true), 'commit' => 0], self::JSON);
        $res->assertUnprocessable();
        $this->assertStringContainsString('Excel', $res->json('errors.file.0'));
        @unlink($path);

        $real = Xlsx::download('c.xlsx', ['name', 'mobile'], [['Rahim', '01711111111']])->getFile()->getPathname();
        $this->post(self::API.'/customers/import',
            ['file' => new UploadedFile($real, 'c.xlsx', null, null, true), 'commit' => 0], self::JSON)
            ->assertOk()->assertJsonPath('data.total', 1);
    }
}
