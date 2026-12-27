<?php

namespace Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Customer\Models\ResellerPackageRate;
use App\Modules\Customer\Models\ResellerTransaction;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** ফেজ ২: রিসেলার ব্যালেন্স, কমিশন ও রিসেলার প্যানেল */
class ResellerTest extends TestCase
{
    use RefreshDatabase;

    private const STUDIO = '/api/v1/studio';

    private const PANEL = '/api/v1/reseller';

    private Branch $branch;

    private Package $package;

    private User $user;

    private Reseller $reseller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $this->package = Package::create(['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000,
            'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        [$this->user, $this->reseller] = $this->makeReseller();
        $this->actingAs($this->user, 'web');
    }

    private function makeReseller(array $attributes = []): array
    {
        $user = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('reseller');
        $reseller = Reseller::create($attributes + ['user_id' => $user->id, 'branch_id' => $this->branch->id, 'name' => 'Net Zone', 'mobile' => '01700000001',
            'commission_type' => 'percent', 'commission_value' => 10, 'credit_limit' => 0, 'status' => 'active']);

        return [$user, $reseller->refresh()];
    }

    private function admin(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('admin'), 'web');
    }

    private function topUp(float $amount): void
    {
        $this->admin();
        $this->postJson(self::STUDIO."/resellers/{$this->reseller->id}/topup", ['amount' => $amount, 'method' => 'cash'])->assertOk();
        $this->actingAs($this->user->fresh(), 'web');
    }

    private function newCustomer(string $username = 'rahim'): Customer
    {
        return Customer::findOrFail($this->postJson(self::PANEL.'/customers', [
            'name' => 'রহিম', 'mobile' => '01711111111', 'address' => 'উত্তরা', 'package_id' => $this->package->id, 'username' => $username, 'password' => 'pw123',
            // এগুলো রিসেলার ঠিক করতে পারে না
            'monthly_fee' => 1, 'discount' => 999, 'grace_days' => 60, 'code' => 'HACK', 'reseller_id' => 999, 'notes' => 'x',
        ])->assertCreated()->json('data.id'));
    }

    private function assertLedger(): void
    {
        $sum = (float) ResellerTransaction::where('reseller_id', $this->reseller->id)->sum('credit') - (float) ResellerTransaction::where('reseller_id', $this->reseller->id)->sum('debit');
        $this->assertEquals(round($sum, 2), (float) $this->reseller->refresh()->balance);
    }

    public function test_new_customer_recharge_and_commission(): void
    {
        $this->topUp(2000);
        $customer = $this->newCustomer();
        $service = $customer->services()->sole();
        $this->assertSame([$this->reseller->id, $this->branch->id], [$customer->reseller_id, $customer->branch_id]);
        $this->assertNotSame('HACK', $customer->code);
        $this->assertEquals([1000, 0, 0], [$service->fee(), $service->discount, $service->grace_days]);
        $this->assertSame('2026-12-10 23:59:59', $service->expiry_at->toDateTimeString()); // বিল না দিলে আজই শেষ

        $this->getJson(self::PANEL."/customers/{$customer->id}")->assertOk()->assertJsonPath('data.open_invoices.0.commission', 100)->assertJsonPath('data.notes', null);
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge")->assertCreated();
        $this->assertEquals(1100, $this->reseller->refresh()->balance); // 2000 - 1000 + 100
        $this->assertSame('paid', Invoice::sole()->status);
        $this->assertSame('reseller_balance', Payment::sole()->method);
        $this->assertSame('2027-01-09', $service->refresh()->expiry_at->toDateString());
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge")->assertStatus(409); // আর বকেয়া নেই
        $this->assertLedger();

        $this->getJson(self::PANEL.'/dashboard')->assertOk()->assertJsonPath('data.month_recharge', 1000)->assertJsonPath('data.month_commission', 100)->assertJsonPath('data.by_status.active', 1);
        $this->getJson(self::PANEL.'/commission')->assertOk()->assertJsonPath('data.months.0', ['month' => '2026-12', 'count' => 1, 'recharge' => 1000, 'commission' => 100]);
        $this->getJson(self::PANEL.'/transactions?filter[type]=commission')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.customer.id', $customer->id);
        $this->getJson(self::PANEL.'/billing/payments')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::PANEL.'/billing/payments/'.Payment::sole()->id)->assertOk();
    }

    public function test_advance_renewal_cannot_double_charge(): void
    {
        $this->topUp(5000);
        $customer = $this->newCustomer();
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge")->assertCreated();
        $body = ['service_id' => $customer->services()->sole()->id, 'expiry_at' => $this->getJson(self::PANEL."/customers/{$customer->id}")->json('data.services.0.expiry_at')];
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge", $body)->assertCreated();
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge", $body)->assertStatus(409); // দুবার চাপ
        $this->assertSame('2027-02-09', $customer->services()->sole()->expiry_at->toDateString());
        $this->assertEquals(3200, $this->reseller->refresh()->balance);
        $this->assertLedger();
    }

    public function test_balance_and_credit_limit(): void
    {
        $this->topUp(800);
        $customer = $this->newCustomer();
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge")->assertStatus(409);
        $this->assertSame(0, Payment::count());
        $this->assertEquals(800, $this->reseller->refresh()->balance);

        $this->reseller->update(['credit_limit' => 100]); // লাগবে 900
        $this->actingAs($this->user->fresh(), 'web');
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge")->assertCreated();
        $this->assertEquals(-100, $this->reseller->refresh()->balance);
    }

    public function test_fixed_commission_and_only_on_monthly_bill(): void
    {
        $this->reseller->update(['commission_type' => 'fixed', 'commission_value' => 50]);
        $this->topUp(5000);
        $customer = $this->newCustomer();
        $this->admin();
        $this->postJson(self::STUDIO."/customers/{$customer->id}/invoices", ['items' => [['description' => 'ONU', 'amount' => 1500, 'item_type' => 'other']], 'due_date' => '2026-12-30'])->assertCreated();

        $this->actingAs($this->user->fresh(), 'web');
        $first = Invoice::orderBy('id')->first();
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge", ['invoice_id' => $first->id])->assertCreated(); // শুধু প্রথমটা
        $this->assertEquals(4050, $this->reseller->refresh()->balance);
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge", ['invoice_id' => $first->id])->assertStatus(409); // আগেই পরিশোধ
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge")->assertCreated();
        $this->assertEquals(2550, $this->reseller->refresh()->balance); // ONU তে কমিশন নেই
        $this->assertLedger();
    }

    public function test_voiding_returns_balance_and_commission(): void
    {
        $this->topUp(2000);
        $customer = $this->newCustomer();
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge")->assertCreated();
        $this->admin();
        $this->postJson(self::STUDIO.'/billing/payments/'.Payment::sole()->id.'/void', ['reason' => 'ভুল'])->assertOk();
        $this->assertEquals(2000, $this->reseller->refresh()->balance);
        $this->assertSame('unpaid', Invoice::sole()->status);
        $total = Invoice::sole()->total;
        $month = $this->getJson(self::STUDIO.'/dashboard')->assertOk()->json('data.resellers.month');
        $this->assertEquals([$total, 0], [$month['billed'], $month['paid']]);
        $this->assertLedger();
        $this->actingAs($this->user->fresh(), 'web');
        $this->getJson(self::PANEL.'/dashboard')->assertJsonPath('data.month_recharge', 0)->assertJsonPath('data.month_commission', 0);
    }

    public function test_reseller_is_confined_to_own_customers(): void
    {
        $this->topUp(5000);
        $mine = $this->newCustomer();
        $this->postJson(self::PANEL."/customers/{$mine->id}/recharge")->assertCreated();
        $service = $mine->services()->sole();
        $payment = Payment::sole();

        [$other] = $this->makeReseller(['name' => 'Other']);
        $this->actingAs($other, 'web');
        $this->getJson(self::PANEL.'/customers')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::PANEL."/customers/{$mine->id}")->assertNotFound();
        $this->putJson(self::PANEL."/customers/{$mine->id}", [])->assertNotFound();
        $this->postJson(self::PANEL."/customers/{$mine->id}/recharge")->assertNotFound();
        $this->getJson(self::PANEL."/services/{$service->id}/password")->assertNotFound();
        $this->putJson(self::PANEL."/services/{$service->id}", [])->assertNotFound();
        $this->getJson(self::PANEL.'/billing/payments')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::PANEL."/billing/payments/{$payment->id}")->assertNotFound();
        $this->getJson(self::PANEL.'/transactions')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::STUDIO.'/customers')->assertForbidden();
        $this->postJson(self::STUDIO."/resellers/{$this->reseller->id}/topup", ['amount' => 1, 'method' => 'cash'])->assertForbidden();

        // অন্যের কানেকশন দিয়ে রিচার্জ নয়
        $theirs = $this->newCustomer('karim');
        $this->postJson(self::PANEL."/customers/{$theirs->id}/recharge", ['service_id' => $service->id, 'expiry_at' => $service->expiry_at->toIso8601String()])->assertNotFound();
    }

    public function test_reseller_edits_only_allowed_fields(): void
    {
        $customer = $this->newCustomer();
        $service = $customer->services()->sole();
        $customer->update(['notes' => 'অফিস নোট', 'kyc_status' => 'verified']);
        $this->putJson(self::PANEL."/customers/{$customer->id}", ['name' => 'নতুন', 'mobile' => '01822222222', 'address' => 'ঢাকা', 'notes' => 'x', 'code' => 'Z', 'nid_number' => '1234567890', 'reseller_id' => null])->assertOk();
        $customer->refresh();
        $this->assertSame(['নতুন', 'অফিস নোট', $this->reseller->id, null], [$customer->name, $customer->notes, $customer->reseller_id, $customer->nid_number]);

        $other = Package::create(['price' => 1, 'name' => 'Cheap'] + $this->package->only(['connection_type', 'download_kbps', 'upload_kbps', 'validity', 'validity_unit', 'status']));
        $this->putJson(self::PANEL."/services/{$service->id}", ['username' => 'rahim2', 'password' => 'new1', 'package_id' => $other->id, 'monthly_fee' => 1, 'discount' => 900])->assertOk();
        $service->refresh();
        $this->assertSame(['rahim2', 'new1', $this->package->id, null, 0.0], [$service->username, $service->password, $service->package_id, $service->monthly_fee, $service->discount]);
    }

    public function test_studio_list_topup_and_adjust(): void
    {
        $this->topUp(500);
        $this->admin();
        $url = self::STUDIO."/resellers/{$this->reseller->id}";
        $this->postJson("{$url}/adjust", ['amount' => -200, 'reason' => 'ফেরত'])->assertOk();
        $this->getJson(self::STUDIO.'/resellers')->assertOk()->assertJsonPath('data.0.balance', 300);
        $this->getJson("{$url}/transactions")->assertOk()->assertJsonPath('data.0.debit', 200);
        $this->postJson("{$url}/topup", ['amount' => 100, 'method' => 'bkash', 'reference' => 'T1'])->assertOk();
        $this->postJson("{$url}/topup", ['amount' => 100, 'method' => 'bkash', 'reference' => 'T1'])->assertUnprocessable();
        $this->assertLedger();

        $outsider = User::factory()->create(['branch_id' => Branch::create(['code' => 'B2', 'name' => 'B2'])->id])->assignRole('manager');
        $this->actingAs($outsider, 'web');
        $this->getJson(self::STUDIO.'/resellers')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("{$url}/topup", ['amount' => 100, 'method' => 'cash'])->assertNotFound();
        $this->actingAs(User::factory()->create()->assignRole('support'), 'web');
        $this->getJson(self::STUDIO.'/resellers')->assertForbidden();
    }

    public function test_unpaid_new_customer_is_suspended_next_day(): void
    {
        $service = $this->newCustomer()->services()->sole();
        $this->travelTo(Carbon::parse('2026-12-11 00:05:00'));
        auth('web')->forgetUser();
        $this->artisan('billing:run');
        $this->assertSame('suspended', CustomerService::withoutGlobalScopes()->find($service->id)->status);
    }

    public function test_package_rate_replaces_commission(): void
    {
        $this->admin();
        $rates = self::STUDIO."/resellers/{$this->reseller->id}/rates";
        $this->putJson($rates, ['rates' => [['package_id' => $this->package->id, 'rate' => 700]]])->assertOk();
        $this->getJson($rates)->assertOk()->assertJsonPath('data.0.rate', 700)->assertJsonPath('data.0.price', 1000);
        $this->actingAs($this->user->fresh(), 'web');
        $this->topUp(2000);
        $customer = $this->newCustomer();
        $this->getJson(self::PANEL.'/customers/options')->assertJsonPath('data.packages.0.rate', 700);
        $this->getJson(self::PANEL."/customers/{$customer->id}")->assertJsonPath('data.open_invoices.0.commission', 300);
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge")->assertCreated();
        $this->assertEquals(1300, $this->reseller->refresh()->balance); // শুধু রেট কাটে
        $this->assertLedger();

        // রেটের চেয়ে কম দামে বিক্রি: পার্থক্যও রিসেলারের ব্যালেন্স থেকে
        $this->admin();
        $this->putJson($rates, ['rates' => [['package_id' => $this->package->id, 'rate' => 1200]]])->assertOk();
        $this->actingAs($this->user->fresh(), 'web');
        $body = ['service_id' => $customer->services()->sole()->id, 'expiry_at' => $this->getJson(self::PANEL."/customers/{$customer->id}")->json('data.services.0.expiry_at')];
        $this->postJson(self::PANEL."/customers/{$customer->id}/recharge", $body)->assertCreated();
        $this->assertEquals(100, $this->reseller->refresh()->balance);
        $this->assertLedger();

        $this->admin();
        $this->postJson(self::STUDIO.'/billing/payments/'.Payment::latest('id')->first()->id.'/void', ['reason' => 'ভুল'])->assertOk();
        $this->assertEquals(1300, $this->reseller->refresh()->balance);
        $this->assertLedger();
        $this->putJson($rates, ['rates' => [['package_id' => $this->package->id, 'rate' => null]]])->assertOk();
        $this->assertSame(0, ResellerPackageRate::count());
        $this->actingAs($this->user->fresh(), 'web');
        $this->putJson($rates, ['rates' => []])->assertForbidden();
    }
}
