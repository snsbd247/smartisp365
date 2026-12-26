<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** ধাপ ১৫: কাস্টমার আইডি দিয়ে লগিন ও PPPoE, পোর্টালের অনুরোধ, Hotspot অর্ডার */
class CustomerPortalTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private const ORIGIN = ['Origin' => 'http://localhost'];

    private Branch $branch;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 11:00:00');
        $this->seed(RoleSeeder::class);
        $this->branch = Branch::create(['name' => 'ঢাকা', 'code' => 'DHK']);
        $this->package = $this->package('Home 20', 1000, 20000);
        $this->staff('admin');
    }

    private function package(string $name, float $price, int $kbps, array $extra = []): Package
    {
        return Package::create($extra + ['name' => $name, 'connection_type' => 'pppoe', 'download_kbps' => $kbps, 'upload_kbps' => $kbps, 'price' => $price, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create()->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function customer(string $mobile = '01711000001', array $extra = []): Customer
    {
        $id = $this->postJson(self::API.'/customers', $extra + ['name' => 'করিম', 'mobile' => $mobile, 'address' => 'মিরপুর', 'branch_id' => $this->branch->id])->assertCreated()->json('data.id');

        return Customer::findOrFail($id);
    }

    private function line(Customer $customer, array $extra = []): TestResponse
    {
        return $this->postJson(self::API."/customers/{$customer->id}/services", $extra + ['package_id' => $this->package->id, 'start_date' => '2026-12-10', 'first_bill' => 'none', 'expiry_date' => '2027-01-10']);
    }

    private function portalLogin(string $login, string $password): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->travel(61)->seconds(); // মিনিটে ৫ বারের সীমা

        return $this->postJson('/api/v1/customer/auth/login', ['login' => $login, 'password' => $password], self::ORIGIN);
    }

    public function test_customer_id_and_mobile_number_open_the_portal(): void
    {
        $customer = $this->customer();
        $this->assertSame('000001', $customer->code);
        $this->portalLogin('000001', '01711000001')->assertOk()->assertJsonPath('data.has_password', false);
        $this->portalLogin('1', '+8801711-000001')->assertOk(); // ছোট করে লেখা আইডি, +88 সহ নম্বর
        $this->portalLogin('000001', '01711000002')->assertUnprocessable();
        $this->portalLogin('000001', '')->assertUnprocessable();
        // আইডির জায়গায় মোবাইল নয়; নম্বরটা কোনো কাস্টমারের কি না তাও বোঝা যায় না
        $known = $this->portalLogin('01711000001', '01711000001')->assertUnprocessable()->json('message');
        $this->assertSame($known, $this->portalLogin('01799999999', '01799999999')->assertUnprocessable()->json('message'));

        // অফিস মোবাইল বদলালে পাসওয়ার্ডও নতুন নম্বর
        $customer->update(['mobile' => '01711000009']);
        $this->portalLogin('000001', '01711000001')->assertUnprocessable();
        $this->portalLogin('000001', '01711000009')->assertOk();

        // নিজে পাসওয়ার্ড দিলে মোবাইল আর চলে না; অফিস আবার মোবাইলে ফেরাতে পারে
        $this->putJson('/api/v1/customer/auth/password', ['password' => 'secret1', 'password_confirmation' => 'secret1'], self::ORIGIN)->assertOk();
        $this->portalLogin('000001', '01711000009')->assertUnprocessable();
        $this->portalLogin('000001', 'secret1')->assertOk()->assertJsonPath('data.has_password', true);
        $this->staff('admin');
        $this->putJson(self::API."/customers/{$customer->id}/portal", ['portal_enabled' => true, 'use_mobile' => true])->assertOk();
        $this->portalLogin('000001', '01711000009')->assertOk();

        $customer->refresh()->forceFill(['portal_enabled' => false])->save();
        $this->portalLogin('000001', '01711000009')->assertForbidden();
    }

    public function test_pppoe_line_gets_customer_id_and_mobile(): void
    {
        $customer = $this->customer();
        foreach (['000001', '000001-2', '000001-3'] as $username) {
            $service = CustomerService::findOrFail($this->line($customer)->assertCreated()->json('data.id'));
            $this->assertSame([$username, '01711000001'], [$service->username, $service->password]);
        }
        // হাতে দিলে সেটাই; পরে মোবাইল বদলালেও চালু লাইনের কিছু বদলায় না
        $own = CustomerService::findOrFail($this->line($customer, ['username' => 'karim', 'password' => 'pw'])->assertCreated()->json('data.id'));
        $this->assertSame(['karim', 'pw'], [$own->username, $own->password]);
        $customer->update(['mobile' => '01711000009']);
        $this->assertSame('01711000001', $service->refresh()->password);
        // এডিটে ইউজারনেম ফাঁকা করা যায় না
        $this->putJson(self::API."/services/{$own->id}", ['package_id' => $this->package->id, 'username' => ''])->assertJsonValidationErrors('username');
        // Static এ ইউজারনেম লাগে না, বসেও না
        $static = $this->package('Static', 2000, 20000, ['connection_type' => 'static']);
        $this->assertNull(CustomerService::findOrFail($this->line($customer, ['package_id' => $static->id, 'ip_address' => '10.1.1.5'])->assertCreated()->json('data.id'))->username);
    }
}
