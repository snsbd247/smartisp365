<?php

namespace Tests\Feature;

use App\Modules\Billing\Models\Coupon;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\Referral;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** রেফারেল পুরস্কার ও কুপনের ছাড় (সাজেশন #৬) */
class ReferralCouponTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private Area $area;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2027-01-05 10:00:00'));
        $branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $zone = Zone::create(['branch_id' => $branch->id, 'name' => 'উত্তরা']);
        $this->area = Area::create(['zone_id' => $zone->id, 'name' => 'সেক্টর ১০']);
        $this->package = Package::create(['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000,
            'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        $this->actingAs(User::factory()->create()->assignRole('admin'), 'web');
    }

    private function customer(string $name, string $mobile): Customer
    {
        $id = $this->postJson(self::API.'/customers', ['name' => $name, 'mobile' => $mobile, 'address' => 'ঢাকা',
            'branch_id' => $this->area->zone->branch_id, 'zone_id' => $this->area->zone_id, 'area_id' => $this->area->id])
            ->assertCreated()->json('data.id');
        $this->postJson(self::API."/customers/{$id}/services", ['package_id' => $this->package->id, 'username' => 'u'.$mobile,
            'password' => 'pppsecret', 'start_date' => today()->toDateString(), 'first_bill' => 'full'])->assertCreated();

        return Customer::findOrFail($id);
    }

    private function enable(float $reward = 300, float $welcome = 0): void
    {
        $this->putJson(self::API.'/referral-settings', ['enabled' => true, 'reward_amount' => $reward, 'reward_referred' => $welcome])->assertOk();
    }

    public function test_referral_reward_lands_on_the_next_bill_after_the_new_customer_pays(): void
    {
        $this->enable(300);
        $old = $this->customer('পুরোনো কাস্টমার', '01711111111');
        $code = $this->getJson(self::API."/customers/{$old->id}/referral")->assertOk()->json('data.code');
        $this->assertMatchesRegularExpression('/^R[A-Z0-9]{7}$/', $code);

        $new = $this->customer('নতুন কাস্টমার', '01822222222');
        $this->postJson(self::API."/customers/{$new->id}/referral", ['code' => $code])->assertCreated();
        $this->assertSame('pending', Referral::sole()->status);

        // নতুন কাস্টমার টাকা দেওয়ার আগে পুরস্কার নেই
        $this->artisan('referrals:apply')->assertSuccessful();
        $this->assertSame('pending', Referral::sole()->status);

        $this->postJson("/api/v1/studio/customers/{$new->id}/payments", ['amount' => 1000, 'method' => 'cash'])->assertCreated();
        $this->assertSame('earned', Referral::sole()->status);

        // পুরোনো কাস্টমারের খোলা বিলে ৩০০ টাকা ছাড়
        $before = Invoice::where('customer_id', $old->id)->sole();
        $this->artisan('referrals:apply')->assertSuccessful();
        $invoice = $before->fresh();
        $this->assertSame([700.0, 300.0], [(float) $invoice->due, (float) $invoice->waived]);
        $referral = Referral::sole();
        $this->assertSame(['applied', $invoice->id], [$referral->status, $referral->invoice_id]);

        // দ্বিতীয়বার আর বসে না
        $this->artisan('referrals:apply')->assertSuccessful();
        $this->assertSame(700.0, (float) $invoice->fresh()->due);
    }

    public function test_new_customer_can_get_a_welcome_discount_and_bad_codes_are_refused(): void
    {
        $this->enable(300, 100);
        $old = $this->customer('পুরোনো', '01711111111');
        $code = $this->getJson(self::API."/customers/{$old->id}/referral")->json('data.code');
        $new = $this->customer('নতুন', '01822222222');

        $this->postJson(self::API."/customers/{$new->id}/referral", ['code' => 'RWRONG12'])->assertStatus(409);
        $this->postJson(self::API."/customers/{$old->id}/referral", ['code' => $code])->assertStatus(409); // নিজের কোড
        $this->postJson(self::API."/customers/{$new->id}/referral", ['code' => $code])->assertCreated();
        $this->assertSame(900.0, (float) Invoice::where('customer_id', $new->id)->sole()->due);

        $this->postJson(self::API."/customers/{$new->id}/referral", ['code' => $code])->assertStatus(409); // দুবার নয়
    }

    public function test_referral_is_off_until_it_is_switched_on(): void
    {
        $old = $this->customer('পুরোনো', '01711111111');
        $code = $this->getJson(self::API."/customers/{$old->id}/referral")->json('data.code');
        $new = $this->customer('নতুন', '01822222222');
        $this->postJson(self::API."/customers/{$new->id}/referral", ['code' => $code])->assertStatus(409);
        $this->assertSame(0, Referral::count());
    }

    public function test_coupon_gives_a_discount_once_per_customer(): void
    {
        $this->postJson(self::API.'/coupons', ['code' => 'eid-25', 'type' => 'percent', 'value' => 25, 'max_uses' => 2,
            'expires_at' => '2027-02-01'])->assertCreated()->assertJsonPath('data.code', 'EID-25');
        $customer = $this->customer('কাস্টমার', '01711111111');

        $this->postJson(self::API."/customers/{$customer->id}/coupon", ['code' => 'eid-25'])
            ->assertOk()->assertJsonPath('data.amount', 250);
        $this->assertSame(750.0, (float) Invoice::where('customer_id', $customer->id)->sole()->due);
        $this->assertSame(1, Coupon::sole()->used_count);

        // একই কাস্টমারে দ্বিতীয়বার নয়
        $this->postJson(self::API."/customers/{$customer->id}/coupon", ['code' => 'EID-25'])->assertStatus(409);
    }

    public function test_coupon_limits_are_respected(): void
    {
        $this->postJson(self::API.'/coupons', ['code' => 'ONE', 'type' => 'fixed', 'value' => 200, 'max_uses' => 1])->assertCreated();
        $this->postJson(self::API.'/coupons', ['code' => 'OLD', 'type' => 'fixed', 'value' => 200, 'expires_at' => '2027-01-01'])->assertCreated();
        $a = $this->customer('ক', '01711111111');
        $b = $this->customer('খ', '01822222222');

        $this->postJson(self::API."/customers/{$a->id}/coupon", ['code' => 'OLD'])->assertStatus(409); // মেয়াদ শেষ
        $this->postJson(self::API."/customers/{$a->id}/coupon", ['code' => 'ONE'])->assertOk();
        $this->postJson(self::API."/customers/{$b->id}/coupon", ['code' => 'ONE'])->assertStatus(409); // সব ব্যবহার হয়ে গেছে

        // ব্যবহার হওয়া কুপন মুছে না গিয়ে বন্ধ হয়
        $this->deleteJson(self::API.'/coupons/'.Coupon::firstWhere('code', 'ONE')->id)->assertOk();
        $this->assertSame('inactive', Coupon::firstWhere('code', 'ONE')->status);
    }

    public function test_portal_shows_the_customers_own_code(): void
    {
        $this->enable(300);
        $customer = $this->customer('কাস্টমার', '01711111111');
        $this->putJson(self::API."/customers/{$customer->id}/portal", ['portal_enabled' => true, 'password' => 'Portal#2027'])->assertOk();

        $this->actingAs($customer->fresh(), 'customer');
        $data = $this->getJson('/api/v1/customer/referral')->assertOk()->json('data');
        $this->assertSame([true, 300.0], [$data['enabled'], (float) $data['reward_amount']]);
        $this->assertMatchesRegularExpression('/^R[A-Z0-9]{7}$/', $data['code']);
    }
}
