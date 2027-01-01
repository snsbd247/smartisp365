<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** পোর্টালে প্যাকেজ আপগ্রেডের অফার (সাজেশন #৭) */
class UpgradeOfferTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private Area $area;

    private Package $home20;

    private Package $home30;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2027-01-05 10:00:00'));
        $branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $zone = Zone::create(['branch_id' => $branch->id, 'name' => 'উত্তরা']);
        $this->area = Area::create(['zone_id' => $zone->id, 'name' => 'সেক্টর ১০']);
        $base = ['connection_type' => 'pppoe', 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active', 'is_public' => true];
        $this->home20 = Package::create($base + ['name' => 'Home 20', 'download_kbps' => 20000, 'upload_kbps' => 20000, 'price' => 1000]);
        $this->home30 = Package::create($base + ['name' => 'Home 30', 'download_kbps' => 30000, 'upload_kbps' => 30000, 'price' => 1300]);
        Package::create($base + ['name' => 'Home 10', 'download_kbps' => 10000, 'upload_kbps' => 10000, 'price' => 700]);
        Package::create(['name' => 'Home 50 (গোপন)', 'download_kbps' => 50000, 'upload_kbps' => 50000, 'price' => 2000, 'is_public' => false] + $base);
        $this->actingAs(User::factory()->create()->assignRole('admin'), 'web');
    }

    /** পুরোনো কাস্টমার, বিল বাকি নেই — পোর্টালে অফার দেখা যায় */
    private function customer(string $mobile = '01711111111', int $monthsOld = 8): Customer
    {
        $id = $this->postJson(self::API.'/customers', ['name' => 'কাস্টমার', 'mobile' => $mobile, 'address' => 'ঢাকা',
            'branch_id' => $this->area->zone->branch_id, 'zone_id' => $this->area->zone_id, 'area_id' => $this->area->id])
            ->assertCreated()->json('data.id');
        $this->postJson(self::API."/customers/{$id}/services", ['package_id' => $this->home20->id, 'username' => 'u'.$mobile,
            'password' => 'pppsecret', 'start_date' => today()->toDateString(), 'first_bill' => 'none', 'expiry_date' => today()->addMonth()->toDateString()])->assertCreated();
        $customer = Customer::findOrFail($id);
        $customer->forceFill(['connection_date' => today()->subMonths($monthsOld)])->saveQuietly();
        $this->putJson(self::API."/customers/{$id}/portal", ['portal_enabled' => true, 'password' => 'Portal#2027'])->assertOk();

        return $customer->fresh();
    }

    private function settings(array $values = []): void
    {
        $this->putJson(self::API.'/packages/upsell', $values + ['enabled' => true, 'min_months' => 3, 'max_offers' => 2, 'allow_due' => false, 'note' => ''])->assertOk();
    }

    private function home(Customer $customer): array
    {
        $this->actingAs($customer->fresh(), 'customer');

        return $this->getJson('/api/v1/customer/home')->assertOk()->json('data');
    }

    public function test_an_old_paid_up_customer_sees_the_next_package_up(): void
    {
        $this->settings();
        $customer = $this->customer();
        $data = $this->home($customer);

        $this->assertCount(1, $data['offers']);
        $offer = $data['offers'][0];
        $this->assertSame('Home 20', $offer['package']);
        // শুধু উপরের পাবলিক প্যাকেজ: Home 30 (Home 10 নিচে, Home 50 গোপন)
        $this->assertSame(['Home 30'], array_column($offer['packages'], 'name'));
        $this->assertSame([300.0, 1.5], [(float) $offer['packages'][0]['extra'], (float) $offer['packages'][0]['faster']]);
    }

    public function test_the_offer_is_off_until_it_is_switched_on(): void
    {
        $customer = $this->customer();
        $this->assertSame([], $this->home($customer)['offers']);
    }

    public function test_new_customers_and_customers_with_dues_get_no_offer(): void
    {
        $this->settings(['min_months' => 6]);
        $young = $this->customer('01811111111', monthsOld: 2);
        $this->assertSame([], $this->home($young)['offers']);

        $this->actingAs(User::factory()->create()->assignRole('admin'), 'web');
        $due = $this->customer('01922222222', monthsOld: 12);
        $this->postJson(self::API."/customers/{$due->id}/invoices", ['items' => [['description' => 'মাসিক বিল', 'amount' => 1000, 'item_type' => 'other']],
            'due_date' => today()->addDays(10)->toDateString()])->assertCreated();
        $this->assertSame([], $this->home($due)['offers']);

        // বকেয়া থাকলেও দেখানোর সেটিংস দিলে অফার ফিরে আসে
        $this->actingAs(User::factory()->create()->assignRole('admin'), 'web');
        $this->settings(['min_months' => 6, 'allow_due' => true]);
        $this->assertCount(1, $this->home($due)['offers']);
    }

    public function test_an_open_package_request_hides_the_offer(): void
    {
        $this->settings();
        $customer = $this->customer();
        $line = $customer->services()->sole();
        $this->actingAs($customer->fresh(), 'customer');
        $this->postJson('/api/v1/customer/requests/package', ['customer_service_id' => $line->id, 'package_id' => $this->home30->id])->assertCreated();
        $this->assertSame([], $this->getJson('/api/v1/customer/home')->assertOk()->json('data.offers'));
    }
}
