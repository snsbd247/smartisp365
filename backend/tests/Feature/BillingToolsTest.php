<?php

namespace Tests\Feature;

use App\Modules\Billing\Models\CustomerTransaction;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** ধাপ ১ (ফেজ ২খ): স্টেটমেন্ট, মওকুফ ও অনুমোদন, অস্থায়ী মেয়াদ, একসাথে মেয়াদ/প্যাকেজ, স্টাফের বিল নেওয়া */
class BillingToolsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private const STAFF = '/api/v1/staff';

    private Branch $branch;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $this->package = $this->package();
        $this->actingAsRole('admin');
    }

    private function package(array $override = []): Package
    {
        return Package::create($override + ['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000,
            'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
    }

    private function actingAsRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function customer(array $override = []): Customer
    {
        return Customer::findOrFail($this->postJson(self::API.'/customers', $override + [
            'name' => 'রহিম উদ্দিন', 'mobile' => '01711111111', 'address' => 'উত্তরা, ঢাকা', 'branch_id' => $this->branch->id,
        ])->assertCreated()->json('data.id'));
    }

    private function service(Customer $customer, array $override = []): CustomerService
    {
        return CustomerService::findOrFail($this->postJson(self::API."/customers/{$customer->id}/services", $override + [
            'package_id' => $this->package->id, 'username' => 'user'.random_int(1, 999999999), 'password' => 'pppsecret',
            'start_date' => today()->toDateString(), 'first_bill' => 'full',
        ])->assertCreated()->json('data.id'));
    }

    private function pay(Customer $customer, float $amount): Payment
    {
        return Payment::findOrFail($this->postJson(self::API."/customers/{$customer->id}/payments", ['amount' => $amount, 'method' => 'cash'])->assertCreated()->json('data.id'));
    }

    private function assertBooksBalance(Customer $customer): void
    {
        $customer->refresh();
        $last = CustomerTransaction::where('customer_id', $customer->id)->orderByDesc('id')->value('balance_after') ?? 0;
        $this->assertEquals((float) $last, $customer->balance);
        $due = (float) Invoice::where('customer_id', $customer->id)->sum('due');
        $advance = (float) Payment::where('customer_id', $customer->id)->sum('unallocated');
        $this->assertEquals($customer->balance, round($due - $advance, 2));
    }

    // ── স্টেটমেন্ট ─────────────────────────────────────────

    public function test_statement_with_opening_and_closing_balance(): void
    {
        $customer = $this->customer();
        $this->service($customer); // ১০ ডিসেম্বর: বিল ১০০০
        $this->travelTo(Carbon::parse('2026-12-15 11:00:00'));
        $this->pay($customer, 400);
        $this->travelTo(Carbon::parse('2026-12-20 11:00:00'));
        $this->postJson(self::API."/customers/{$customer->id}/invoices", [
            'items' => [['description' => 'রাউটার', 'amount' => 200, 'item_type' => 'other']], 'due_date' => '2026-12-25',
        ])->assertCreated();

        $url = self::API."/customers/{$customer->id}/statement";
        $this->getJson("{$url}?from=2026-12-14&to=2026-12-31")->assertOk()
            ->assertJsonPath('data.opening', 1000)->assertJsonPath('data.debit', 200)->assertJsonPath('data.credit', 400)
            ->assertJsonPath('data.closing', 800)->assertJsonCount(2, 'data.rows')
            ->assertJsonPath('data.rows.0.type', 'payment')->assertJsonPath('data.rows.0.balance', 600);
        $this->getJson("{$url}?from=2026-12-01&to=2026-12-31")->assertJsonPath('data.opening', 0)->assertJsonCount(3, 'data.rows')
            ->assertJsonPath('data.closing', 800)->assertJsonPath('data.rows.0.ref', Invoice::orderBy('id')->first()->number);
        $this->getJson("{$url}?from=2026-12-31&to=2026-12-01")->assertUnprocessable()->assertJsonValidationErrors('to');

        $response = $this->get("{$url}/export?from=2026-12-01&to=2026-12-31")->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));

        $this->actingAsRole('support'); // billing.view আছে
        $this->getJson("{$url}?from=2026-12-01&to=2026-12-31")->assertOk();
        $this->getJson(self::API.'/customer-form')->assertOk();
    }

    public function test_customer_form_terms_are_saved_with_company(): void
    {
        $company = $this->getJson(self::API.'/settings/company')->json('data');
        $this->putJson(self::API.'/settings/company', ['name' => 'Smart Net', 'form_terms' => "১. বিল মাসের ১০ তারিখের মধ্যে\n২. রাউটার কোম্পানির"] + $company)->assertOk();
        $this->getJson(self::API.'/customer-form')->assertOk()->assertJsonPath('data.name', 'Smart Net')
            ->assertJsonPath('data.form_terms', "১. বিল মাসের ১০ তারিখের মধ্যে\n২. রাউটার কোম্পানির");
        $this->getJson('/api/v1/public/company')->assertJsonMissingPath('data.form_terms');
    }

    // ── মওকুফ ও অনুমোদন ─────────────────────────────────────

    public function test_large_waiver_waits_for_approval(): void
    {
        $customer = $this->customer();
        $this->service($customer);
        $invoice = Invoice::sole();
        $url = self::API."/billing/invoices/{$invoice->id}/waive";
        $accountant = $this->actingAsRole('accountant'); // billing.manage আছে, billing.approve নেই

        $this->postJson($url, ['amount' => 300])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($url, ['amount' => 1001, 'reason' => 'x'])->assertStatus(409);
        $this->postJson($url, ['amount' => 600, 'reason' => 'নেটওয়ার্ক সমস্যা'])->assertStatus(202)->assertJsonPath('data.pending', true);
        $this->assertEquals(1000, $invoice->refresh()->due);
        $this->postJson($url, ['amount' => 10, 'reason' => 'আবার'])->assertStatus(409); // একটা অনুরোধ অপেক্ষায়
        $approval = ApprovalRequest::sole();
        $this->assertSame(['bill_waiver', 'pending', $this->branch->id], [$approval->type, $approval->status, $approval->branch_id]);
        $this->postJson(self::API."/approvals/{$approval->id}/approve")->assertForbidden();
        $this->getJson(self::API.'/approvals')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.can_cancel', true)->assertJsonPath('data.0.can_decide', false);
        $this->getJson(self::API.'/approvals/count')->assertJsonPath('data.pending', 0);

        $this->actingAsRole('admin');
        $this->getJson(self::API.'/approvals/count')->assertJsonPath('data.pending', 1);
        $this->getJson(self::API.'/approvals?filter[status]=pending')->assertJsonPath('data.0.can_decide', true)
            ->assertJsonPath('data.0.customer.id', $customer->id)->assertJsonPath('data.0.payload.invoice_number', $invoice->number);
        $this->postJson(self::API."/approvals/{$approval->id}/approve", ['note' => 'ঠিক আছে'])->assertOk();
        $this->postJson(self::API."/approvals/{$approval->id}/approve")->assertStatus(409);
        $invoice->refresh();
        $this->assertEquals([600, 400, 400], [$invoice->waived, $invoice->total, $invoice->due]);
        $this->assertSame('approved', $approval->refresh()->status);
        $this->assertEquals(400, $customer->refresh()->balance);
        $this->assertBooksBalance($customer);

        // ছোট অঙ্ক সাথে সাথে; সীমার হিসাব বিলের মোট মওকুফ ধরে
        $this->actingAs($accountant, 'web');
        $this->postJson($url, ['amount' => 50, 'reason' => 'ছোট'])->assertStatus(202); // 600 + 50 > 500
        $second = ApprovalRequest::where('status', 'pending')->sole();
        $this->postJson(self::API."/approvals/{$second->id}/cancel")->assertOk();
        $this->actingAsRole('admin');
        $this->putJson(self::API.'/billing/settings', ['waiver_approval_above' => 700] + $this->getJson(self::API.'/billing/settings')->json('data'))->assertOk();
        $this->actingAs($accountant, 'web');
        $this->postJson($url, ['amount' => 50, 'reason' => 'ছোট'])->assertOk()->assertJsonPath('data.pending', false);
        $this->assertEquals(350, $invoice->refresh()->due);

        // বাতিলে কারণ লাগে, বিল বদলায় না
        $this->postJson($url, ['amount' => 350, 'reason' => 'পুরোটা'])->assertStatus(202);
        $third = ApprovalRequest::where('status', 'pending')->sole();
        $this->actingAsRole('manager'); // ডিফল্টে billing.approve নেই
        $this->postJson(self::API."/approvals/{$third->id}/reject", ['note' => 'না'])->assertForbidden();
        $this->actingAsRole('admin');
        $this->postJson(self::API."/approvals/{$third->id}/reject")->assertUnprocessable();
        $this->postJson(self::API."/approvals/{$third->id}/reject", ['note' => 'অনেক বেশি'])->assertOk();
        $this->assertEquals(350, $invoice->refresh()->due);
        $this->assertBooksBalance($customer);
    }

    public function test_approval_fails_when_invoice_changed_meanwhile(): void
    {
        $customer = $this->customer();
        $this->service($customer);
        $invoice = Invoice::sole();
        $this->actingAsRole('accountant');
        $this->postJson(self::API."/billing/invoices/{$invoice->id}/waive", ['amount' => 900, 'reason' => 'x'])->assertStatus(202);
        $this->pay($customer, 500);
        $this->actingAsRole('admin');
        $this->postJson(self::API.'/approvals/'.ApprovalRequest::sole()->id.'/approve')->assertStatus(409);
        $this->assertSame('pending', ApprovalRequest::sole()->status); // কাজ হয়নি, তাই অপেক্ষাতেই
        $this->assertBooksBalance($customer);
    }

    // ── অস্থায়ী মেয়াদ ──────────────────────────────────────

    public function test_temporary_extension_until_promised_date(): void
    {
        Role::findByName('support')->givePermissionTo('billing.collect');
        $customer = $this->customer();
        $service = $this->service($customer); // প্রথম বিল দেওয়ার শেষ দিন ১৭ ডিসেম্বর
        $this->travelTo(Carbon::parse('2026-12-18 10:00:00'));
        $this->artisan('billing:run');
        $this->assertSame(['suspended', 'due'], [$service->refresh()->status, $service->suspend_reason]);

        $url = self::API."/services/{$service->id}/temp-extend";
        $this->actingAsRole('support');
        $this->postJson($url, ['days' => 4, 'reason' => 'x'])->assertUnprocessable(); // সর্বোচ্চ ৩
        $this->postJson($url, ['days' => 2, 'reason' => 'শুক্রবার দেবে'])->assertOk();
        $service->refresh();
        $this->assertSame(['active', '2026-12-20 23:59:59'], [$service->status, $service->temp_extend_until->toDateTimeString()]);
        $invoice = Invoice::where('customer_id', $customer->id)->sole(); // বন্ধ থাকার দিন বাদ: বিলের মেয়াদ চালু হওয়ার দিন থেকে
        $this->assertSame(['2026-12-18', '2027-01-17'], [$invoice->period_start->toDateString(), $invoice->period_end->toDateString()]);
        $this->postJson($url, ['days' => 1, 'reason' => 'x'])->assertStatus(409); // এখনো চলছে
        $this->getJson(self::API."/customers/{$customer->id}")->assertJsonPath('data.services.0.temp_extend_used', true);

        $this->travelTo(Carbon::parse('2026-12-20 18:00:00'));
        $this->artisan('billing:run');
        $this->assertSame('active', $service->refresh()->status);
        $this->travelTo(Carbon::parse('2026-12-21 01:00:00'));
        $this->artisan('billing:run');
        $this->assertSame('suspended', $service->refresh()->status); // কথা রাখেনি

        $this->postJson($url, ['days' => 1, 'reason' => 'আবার'])->assertStatus(409); // বিল দেওয়ার আগে একবারই
        $this->actingAsRole('accountant'); // billing.manage থাকলে আবার দেওয়া যায়
        $this->postJson($url, ['days' => 1, 'reason' => 'শেষবার'])->assertOk();
        $this->pay($customer, 1000);
        $service->refresh();
        $this->assertSame(['active', null], [$service->status, $service->temp_extend_until]);
        $this->assertSame('2027-01-20', $service->expiry_at->toDateString()); // আবার বন্ধ হয়ে ২১ তারিখে চালু, মেয়াদ সেদিন থেকে
        $this->artisan('billing:run');
        $this->assertSame('active', $service->refresh()->status);

        $this->actingAsRole('admin');
        $this->putJson(self::API.'/billing/settings', ['temp_extend_max_days' => 0] + $this->getJson(self::API.'/billing/settings')->json('data'))->assertOk();
        $this->postJson($url, ['days' => 1, 'reason' => 'x'])->assertStatus(409);
        $this->assertTrue(AuditLog::where('action', 'temp_extended')->exists());
    }

    public function test_temporary_extension_refusals(): void
    {
        $customer = $this->customer();
        $service = $this->service($customer);
        $url = self::API."/services/{$service->id}/temp-extend";
        $this->postJson($url, ['days' => 3, 'reason' => 'x'])->assertStatus(409); // মেয়াদ ১৭ তারিখ পর্যন্ত আছেই
        $this->putJson(self::API."/services/{$service->id}/status", ['status' => 'suspended'])->assertOk();
        $this->travelTo(Carbon::parse('2026-12-18 10:00:00'));
        $this->postJson($url, ['days' => 3, 'reason' => 'x'])->assertStatus(409); // হাতে বন্ধ
        $this->actingAsRole('support'); // billing.collect নেই
        $this->postJson($url, ['days' => 1, 'reason' => 'x'])->assertForbidden();
    }

    // ── একসাথে অনেক কানেকশন ────────────────────────────────

    public function test_bulk_extension_moves_expiry_and_next_bill(): void
    {
        $zoneA = Zone::create(['branch_id' => $this->branch->id, 'name' => 'A']);
        $zoneB = Zone::create(['branch_id' => $this->branch->id, 'name' => 'B']);
        $c1 = $this->customer(['zone_id' => $zoneA->id]);
        $s1 = $this->service($c1);
        $this->pay($c1, 1000); // ৯ জানুয়ারি পর্যন্ত
        $c2 = $this->customer(['zone_id' => $zoneB->id, 'mobile' => '01722222222']);
        $s2 = $this->service($c2);
        $this->pay($c2, 1000);
        $c3 = $this->customer(['zone_id' => $zoneA->id, 'mobile' => '01733333333']);
        $s3 = $this->service($c3, ['first_bill' => 'prorated', 'billing_day' => 1]); // ১০–৩১ ডিসেম্বর
        $this->pay($c3, Invoice::where('customer_id', $c3->id)->sole()->due);
        $c4 = $this->customer(['zone_id' => $zoneA->id, 'mobile' => '01744444444']);
        $s4 = $this->service($c4, ['first_bill' => 'prorated', 'billing_day' => 5]); // ১০ ডিসেম্বর – ৪ জানুয়ারি
        $this->pay($c4, Invoice::where('customer_id', $c4->id)->sole()->due);

        $this->travelTo(Carbon::parse('2026-12-27 10:00:00'));
        $this->artisan('billing:run'); // c3 এর জানুয়ারির বিল তৈরি; বাকিদের এখনো না
        $next3 = Invoice::where('customer_id', $c3->id)->whereIn('status', Invoice::OPEN)->sole();
        $this->assertSame(['2027-01-01', '2027-01-31'], [$next3->period_start->toDateString(), $next3->period_end->toDateString()]);

        $url = self::API.'/services/bulk/extend';
        $body = ['filter' => ['zone_id' => $zoneA->id], 'days' => 3, 'reason' => 'ফাইবার কাটা ছিল'];
        $this->postJson($url, $body + ['preview' => true])->assertOk()->assertJsonPath('data.count', 3);
        $this->postJson($url, ['days' => 16] + $body)->assertUnprocessable();
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.count', 3);

        $this->assertSame('2027-01-12', $s1->refresh()->expiry_at->toDateString());
        $this->assertSame('2027-01-09', $s2->refresh()->expiry_at->toDateString());
        $this->assertSame('2027-01-03', $s3->refresh()->expiry_at->toDateString());
        $this->assertSame('2027-01-07', $s4->refresh()->expiry_at->toDateString());
        // নির্দিষ্ট তারিখের কাস্টমার: শেষ তারিখ একই, বাড়তি ৩ দিনের টাকা মওকুফ
        $next3->refresh();
        $this->assertSame(['2027-01-04', '2027-01-31'], [$next3->period_start->toDateString(), $next3->period_end->toDateString()]);
        $this->assertEquals([96.77, 903.23], [$next3->waived, $next3->due]);

        $this->travelTo(Carbon::parse('2027-01-08 10:00:00'));
        $this->artisan('billing:run');
        $next1 = Invoice::where('customer_id', $c1->id)->whereIn('status', Invoice::OPEN)->sole();
        $this->assertSame(['2027-01-13', '2027-02-12'], [$next1->period_start->toDateString(), $next1->period_end->toDateString()]);
        $this->assertEquals(1000, $next1->total);
        // বিল না থাকা অবস্থায় মেয়াদ বেড়েছিল: পরের তারিখ পর্যন্ত আনুপাতিক বিল
        $next4 = Invoice::where('customer_id', $c4->id)->whereIn('status', Invoice::OPEN)->sole();
        $this->assertSame(['2027-01-08', '2027-02-04'], [$next4->period_start->toDateString(), $next4->period_end->toDateString()]);
        $this->assertEquals(903.23, $next4->total);

        $this->pay($c3, 903.23);
        $this->assertSame('2027-01-31', $s3->refresh()->expiry_at->toDateString());
        foreach ([$c1, $c2, $c3, $c4] as $customer) {
            $this->assertBooksBalance($customer);
        }
        $this->assertSame(3, AuditLog::where('action', 'expiry_extended')->count());

        $this->actingAsRole('support');
        $this->postJson($url, $body)->assertForbidden();
    }

    public function test_bulk_package_change(): void
    {
        $bigger = $this->package(['name' => 'Home 30', 'price' => 1200]);
        $hotspot = $this->package(['name' => 'Hotspot', 'connection_type' => 'hotspot', 'price' => 300]);
        $s1 = $this->service($this->customer());
        $s2 = $this->service($this->customer(['mobile' => '01722222222']));
        $other = $this->service($this->customer(['mobile' => '01733333333']), ['package_id' => $bigger->id]);

        $url = self::API.'/services/bulk/package';
        $this->postJson($url, ['to_package_id' => $bigger->id, 'reason' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('filter.package_id');
        $body = ['filter' => ['package_id' => $this->package->id], 'to_package_id' => $bigger->id, 'reason' => 'স্পিড আপগ্রেড'];
        $this->postJson($url, ['to_package_id' => $hotspot->id] + $body)->assertUnprocessable();
        $this->postJson($url, $body + ['preview' => true])->assertJsonPath('data.count', 2);
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.count', 2);
        $this->assertSame([$bigger->id, $bigger->id, $bigger->id], [$s1->refresh()->package_id, $s2->refresh()->package_id, $other->refresh()->package_id]);
        $this->assertSame(2, AuditLog::where('action', 'package_changed')->count());

        $this->postJson(self::API."/services/{$s1->id}/invoice")->assertStatus(409); // আগের বিল বাকি
        $this->pay($s1->customer, 1000);
        $this->postJson(self::API."/services/{$s1->id}/invoice")->assertCreated();
        $this->assertEquals(1200, Invoice::latest('id')->first()->total); // পরের বিল থেকে নতুন দাম
    }

    // ── স্টাফ প্যানেল ───────────────────────────────────────

    public function test_collector_searches_and_collects(): void
    {
        $customer = $this->customer(['name' => 'Karim Mia']);
        $this->service($customer);
        $far = Branch::create(['code' => 'FAR', 'name' => 'Far']);
        $this->customer(['name' => 'Karim Far', 'mobile' => '01799999999', 'branch_id' => $far->id]);

        $collector = $this->actingAsRole('collector', ['branch_id' => $this->branch->id]);
        $this->getJson(self::STAFF.'/customers?filter[search]=k')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::STAFF.'/customers?filter[search]=karim')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.balance', 1000);
        $this->getJson(self::STAFF."/customers/{$customer->id}")->assertOk()->assertJsonCount(1, 'data.open_invoices')
            ->assertJsonPath('data.can_collect', true);

        $url = self::STAFF."/customers/{$customer->id}/payments";
        $this->postJson($url, ['amount' => 1000, 'method' => 'bank'])->assertUnprocessable();
        $this->postJson($url, ['amount' => 1000, 'method' => 'bkash'])->assertUnprocessable()->assertJsonValidationErrors('reference');
        $id = $this->postJson($url, ['amount' => 1000, 'method' => 'cash', 'paid_at' => '2026-12-01'])->assertCreated()
            ->assertJsonPath('data.invoices.0.amount', 1000)->json('data.id');
        $this->assertSame('paid', Invoice::sole()->status);
        $this->assertSame(today()->toDateString(), Payment::find($id)->paid_at->toDateString()); // আগের তারিখ দেওয়া যায় না
        $this->getJson(self::STAFF.'/payments')->assertOk()->assertJsonPath('data.total', 1000)->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.by_method.cash', 1000);
        $this->getJson(self::STAFF."/payments/{$id}")->assertOk();

        $this->actingAsRole('collector', ['branch_id' => $this->branch->id]);
        $this->getJson(self::STAFF."/payments/{$id}")->assertNotFound(); // অন্যের রসিদ
        $this->getJson(self::STAFF.'/payments')->assertJsonPath('data.count', 0);
        $this->actingAsRole('technician', ['branch_id' => $this->branch->id]);
        $this->getJson(self::STAFF."/customers/{$customer->id}")->assertJsonPath('data.can_collect', false);
        $this->postJson($url, ['amount' => 10, 'method' => 'cash'])->assertForbidden();
        $this->actingAsRole('admin');
        $this->getJson(self::STAFF.'/customers?filter[search]=karim')->assertForbidden(); // Studio ইউজার স্টাফ প্যানেলে নয়
        $this->assertSame($collector->id, Payment::find($id)->collected_by);
    }
}
