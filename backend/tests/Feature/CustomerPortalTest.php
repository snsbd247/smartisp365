<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Notification\Services\SmsSettings;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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

    public function test_password_change_ends_other_logins(): void
    {
        $customer = $this->customer();
        $me = '/api/v1/customer/auth/me';
        $this->portalLogin('000001', '01711000001')->assertOk();
        $this->getJson($me, self::ORIGIN)->assertOk();

        // নিজে বদলালে এই ফোন লগিন থাকে, "মনে রাখুন" এর পুরনো কুকি বাতিল
        $token = $customer->refresh()->remember_token;
        $this->putJson('/api/v1/customer/auth/password', ['password' => 'secret1', 'password_confirmation' => 'secret1'], self::ORIGIN)->assertOk();
        $this->assertNotSame($token, $customer->refresh()->remember_token);
        $this->getJson($me, self::ORIGIN)->assertOk();

        // অন্য ফোন বা অফিস থেকে বদলালে এই লগিন শেষ
        $customer->setPortalPassword('secret2')->save();
        $this->app['auth']->forgetGuards();
        $this->getJson($me, self::ORIGIN)->assertUnauthorized();
        $this->portalLogin('000001', 'secret2')->assertOk();
        $this->getJson($me, self::ORIGIN)->assertOk();
    }

    /** অ্যাপের অনুরোধ: Origin নেই, সেশন নেই, শুধু Bearer টোকেন */
    private function appJson(string $method, string $uri, ?string $token, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->flushHeaders();

        return $this->json($method, '/api/v1/customer/'.$uri, $data, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    private function appLogin(string $device, string $password = '01711000001'): TestResponse
    {
        $this->travel(61)->seconds();

        return $this->appJson('POST', 'auth/login', null, ['login' => '000001', 'password' => $password, 'device_name' => $device]);
    }

    public function test_app_token_login_and_logout(): void
    {
        $customer = $this->customer();
        $old = $this->appLogin('Pixel')->assertOk()->assertJsonPath('data.code', '000001')->json('data.token');
        $this->assertNotEmpty($old);
        $this->appJson('GET', 'home', $old)->assertOk()->assertJsonPath('data.customer.code', '000001');
        $this->appJson('GET', 'auth/me', $old)->assertOk();

        // একই ফোনে আবার লগিন করলে আগের টোকেন বাতিল, অন্য ফোনেরটা থাকে
        $new = $this->appLogin('Pixel')->assertOk()->json('data.token');
        $tab = $this->appLogin('Tab')->assertOk()->json('data.token');
        $this->assertSame(2, $customer->tokens()->count());
        $this->appJson('GET', 'home', $old)->assertUnauthorized();
        $this->appJson('POST', 'auth/logout', $new)->assertOk();
        $this->appJson('GET', 'home', $new)->assertUnauthorized();
        $this->appJson('GET', 'home', $tab)->assertOk();

        // পোর্টাল বন্ধ করলে টোকেনও বাতিল, তাই ফোনে আর কিছু খোলে না
        $customer->forceFill(['portal_enabled' => false])->save();
        $this->appJson('GET', 'home', $tab)->assertUnauthorized();
        $this->assertSame(0, $customer->tokens()->count());
    }

    public function test_web_login_gets_no_token(): void
    {
        $customer = $this->customer();
        $this->portalLogin('000001', '01711000001')->assertOk()->assertJsonMissingPath('data.token');
        $this->getJson('/api/v1/customer/home', self::ORIGIN)->assertOk();
        $this->assertSame(0, $customer->tokens()->count());
    }

    public function test_password_change_revokes_app_tokens(): void
    {
        $customer = $this->customer();
        $token = $this->appLogin('Pixel')->assertOk()->json('data.token');
        $this->appJson('PUT', 'auth/password', $token, ['password' => 'secret1', 'password_confirmation' => 'secret1'])->assertOk();
        $this->appJson('GET', 'home', $token)->assertUnauthorized();

        // অফিস থেকে বদলালেও
        $token = $this->appLogin('Pixel', 'secret1')->assertOk()->json('data.token');
        $this->staff('admin');
        $this->putJson(self::API."/customers/{$customer->id}/portal", ['portal_enabled' => true, 'use_mobile' => true])->assertOk();
        $this->appJson('GET', 'home', $token)->assertUnauthorized();
    }

    public function test_live_speed_is_only_for_own_line(): void
    {
        $mine = $this->line($this->customer())->assertCreated()->json('data.id');
        $other = $this->line($this->customer('01711000002'))->assertCreated()->json('data.id');
        $token = $this->appLogin('Pixel')->assertOk()->json('data.token');

        // রাউটার বাছা নেই: error নয়, গতি null
        $this->appJson('GET', "services/{$mine}/live", $token)->assertOk()->assertJsonPath('data.online', false)
            ->assertJsonPath('data.up', null)->assertJsonPath('data.down', null)->assertJsonStructure(['data' => ['at']]);
        $this->appJson('GET', "services/{$other}/live", $token)->assertNotFound();
        // কারণ জানানো হয়: রাউটার বাছা নেই
        $this->appJson('GET', "services/{$mine}/live", $token)->assertJsonPath('data.unavailable', 'no_router')
            ->assertJsonPath('data.onu', null);
    }

    public function test_connection_device_and_sessions_are_only_for_own_line(): void
    {
        $mine = $this->line($this->customer())->assertCreated()->json('data.id');
        $other = $this->line($this->customer('01711000002'))->assertCreated()->json('data.id');
        $token = $this->appLogin('Pixel')->assertOk()->json('data.token');

        $this->appJson('GET', "services/{$mine}/connection", $token)->assertOk()
            ->assertJsonPath('data.id', $mine)->assertJsonPath('data.unavailable', 'no_router')
            ->assertJsonStructure(['data' => ['package', 'ip', 'mac', 'router', 'area', 'uptime_seconds', 'usage']]);
        $this->appJson('GET', "services/{$mine}/device", $token)->assertOk()
            ->assertJsonPath('data.onu', null)->assertJsonPath('data.unavailable', 'no_onu');
        $this->appJson('GET', "services/{$mine}/sessions", $token)->assertOk()->assertJsonPath('data', []);

        foreach (['connection', 'device', 'sessions'] as $path) {
            $this->appJson('GET', "services/{$other}/{$path}", $token)->assertNotFound();
        }
    }

    public function test_one_password_cannot_be_tried_on_every_id(): void
    {
        $this->customer();
        for ($i = 1; $i <= 30; $i++) { // একই নম্বর, আলাদা আইডি, আলাদা IP
            $this->app['auth']->forgetGuards();
            $this->withServerVariables(['REMOTE_ADDR' => "10.9.0.{$i}"])
                ->postJson('/api/v1/customer/auth/login', ['login' => (string) (100 + $i), 'password' => $i % 2 ? '01711000001' : '+8801711000001'], self::ORIGIN)->assertUnprocessable();
        }
        $this->portalLogin('000001', '01711000001')->assertStatus(429);
        $this->portalLogin('000001', 'other')->assertUnprocessable(); // অন্য পাসওয়ার্ড আটকায় না
        $this->travel(61)->minutes();
        $this->portalLogin('000001', '01711000001')->assertOk();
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

    public function test_package_change_request(): void
    {
        $up = $this->package('Home 40', 1500, 40000, ['is_public' => true]);
        $this->package('গোপন', 5000, 90000);
        $this->package('ঘণ্টার', 10, 5000, ['is_public' => true, 'validity_unit' => 'hour', 'connection_type' => 'hotspot']);
        $customer = $this->customer();
        $id = $this->line($customer, ['monthly_fee' => 900, 'discount' => 100])->assertCreated()->json('data.id');
        $other = $this->line($this->customer('01711000002'))->json('data.id');
        $office = $this->staff('admin');

        $this->app['auth']->forgetGuards();
        $this->actingAs($customer, 'customer');
        $options = $this->getJson('/api/v1/customer/requests/options')->assertOk()->json('data');
        $this->assertSame(['Home 40'], array_column($options['packages'], 'name'));
        $this->assertEquals(800, $options['services'][0]['monthly']);
        $ask = fn (int $line, int $package) => $this->postJson('/api/v1/customer/requests/package', ['customer_service_id' => $line, 'package_id' => $package, 'note' => 'বেশি গতি চাই']);
        $ask($other, $up->id)->assertUnprocessable(); // অন্যের লাইন
        $ask($id, $this->package->id)->assertUnprocessable();
        $ask($id, $up->id)->assertCreated()->assertJsonPath('data.old_fee', 800)->assertJsonPath('data.new_fee', 1400)->assertJsonPath('data.number', 'SR000001')->assertJsonMissingPath('data.customer');
        $ask($id, $up->id)->assertStatus(409);
        $this->assertSame(['package'], $this->getJson('/api/v1/customer/requests/options')->json('data.services.0.open'));
        // তুলে নিয়ে আবার দেওয়া যায়
        $this->postJson('/api/v1/customer/requests/1/cancel')->assertOk();
        $this->postJson('/api/v1/customer/requests/1/cancel')->assertStatus(409);
        $ask($id, $up->id)->assertCreated();

        $this->assertSame(1, $office->notifications()->where('data', 'like', '%SR000002%')->count());
        $this->actingAs($office, 'web');
        $this->getJson(self::API.'/field/counts')->assertJsonPath('data.service_requests', 1);
        $this->getJson(self::API.'/service-requests')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.customer.code', '000001');
        $this->postJson(self::API.'/service-requests/2/approve', ['reply' => 'হয়ে গেছে'])->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.timeline.1.new', 'completed');
        $service = CustomerService::findOrFail($id);
        $this->assertSame([$up->id, null, 100.0, '2027-01-10'], [$service->package_id, $service->monthly_fee, $service->discount, $service->expiry_at->toDateString()]);
        $this->postJson(self::API.'/service-requests/2/approve')->assertStatus(409);
        $this->assertSame(0, $customer->invoices()->count()); // নতুন দাম পরের বিল থেকে

        // অনুমতি: টেকনিশিয়ান দেখে না, হিসাবরক্ষক সিদ্ধান্ত দিতে পারে না
        $this->actingAs($customer, 'customer');
        $down = $this->package('Home 10', 500, 10000, ['is_public' => true]);
        $ask($id, $down->id)->assertCreated()->assertJsonPath('data.new_fee', 400);
        $this->staff('accountant');
        $this->postJson(self::API.'/service-requests/3/approve')->assertForbidden();
        $this->actingAs($office, 'web');
        $this->postJson(self::API.'/service-requests/3/reject', [])->assertUnprocessable();
        $this->postJson(self::API.'/service-requests/3/reject', ['reason' => 'বকেয়া আছে'])->assertOk();
        $this->actingAs($customer, 'customer');
        $this->getJson('/api/v1/customer/requests')->assertJsonPath('meta.total', 3)->assertJsonPath('data.0.reply', 'বকেয়া আছে')->assertJsonPath('data.0.status', 'rejected');
    }

    public function test_line_transfer_from_request_to_new_address(): void
    {
        $zone = Zone::create(['branch_id' => $this->branch->id, 'name' => 'উত্তরা']);
        $area = Area::create(['zone_id' => $zone->id, 'name' => 'সেক্টর ১০']);
        $far = Zone::create(['branch_id' => Branch::create(['name' => 'খুলনা', 'code' => 'KHL'])->id, 'name' => 'সোনাডাঙ্গা']);
        $customer = $this->customer(extra: ['lat' => 23.8, 'lng' => 90.3]);
        $line = $this->line($customer)->json('data.id');
        $tech = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('technician');
        $office = $this->staff('admin');

        $ask = fn (array $extra = []) => $this->actingAs($customer, 'customer')->postJson('/api/v1/customer/requests/transfer', $extra + ['customer_service_id' => $line, 'address' => 'বাসা ৫, রোড ৭, উত্তরা', 'preferred_date' => '2026-12-15']);
        $ask(['address' => ''])->assertJsonValidationErrors('address');
        $ask(['preferred_date' => '2026-12-01'])->assertJsonValidationErrors('preferred_date');
        $ask(['zone_id' => $far->id])->assertJsonValidationErrors('zone_id');
        $id = $ask(['zone_id' => $zone->id, 'lat' => 23.87, 'lng' => 90.4])->assertCreated()->json('data.id');
        $ask()->assertStatus(409);

        $this->actingAs($office, 'web');
        $this->postJson(self::API."/service-requests/{$id}/approve", ['charge' => 500, 'zone_id' => $zone->id, 'area_id' => $area->id, 'assigned_to' => $tech->id, 'scheduled_at' => '2026-12-15 10:00:00'])
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.invoice.total', 500)->assertJsonPath('data.place', 'সেক্টর ১০, উত্তরা');
        $order = WorkOrder::sole();
        $this->assertSame(['shifting', 'বাসা ৫, রোড ৭, উত্তরা', $area->id, 23.87, $tech->id], [$order->type, $order->address, $order->area_id, $order->lat, $order->assigned_to]);
        $this->assertStringContainsString('মিরপুর', $order->description);
        $this->assertSame('মিরপুর', $customer->refresh()->address); // কাজ শেষ না হওয়া পর্যন্ত আগেরটাই
        $this->assertEquals(500, $customer->balance);

        // টেকনিশিয়ানের কাজ বাতিল হলে নতুন কাজ খোলা যায়
        $this->postJson(self::API."/service-requests/{$id}/reschedule")->assertStatus(409);
        $this->postJson(self::API."/work-orders/{$order->id}/cancel", ['reason' => 'বৃষ্টি'])->assertOk();
        $this->postJson(self::API."/service-requests/{$id}/reschedule", ['assigned_to' => $tech->id])->assertOk();
        $order = WorkOrder::latest('id')->first();

        $this->actingAs($customer, 'customer');
        $this->getJson('/api/v1/customer/requests')->assertJsonPath('data.0.visit.staff', $tech->name)->assertJsonPath('data.0.charge', 500);
        $this->actingAs($office, 'web');
        $this->postJson(self::API."/work-orders/{$order->id}/complete", ['note' => 'নতুন বাসায় লাইন চালু'])->assertOk();
        $customer->refresh();
        $this->assertSame(['বাসা ৫, রোড ৭, উত্তরা', $zone->id, $area->id, 23.87], [$customer->address, $customer->zone_id, $customer->area_id, (float) $customer->lat]);
        $this->getJson(self::API."/service-requests/{$id}")->assertJsonPath('data.status', 'completed');

        // অনুমোদনের পরও বাতিল করা যায়: কাজ ও না-দেওয়া চার্জের বিল বাতিল হয়
        $id = $ask(['address' => 'অন্য বাসা'])->assertCreated()->json('data.id');
        $this->actingAs($office, 'web');
        $this->postJson(self::API."/service-requests/{$id}/approve", ['charge' => 300])->assertOk();
        $this->assertEquals(800, $customer->refresh()->balance);
        $this->postJson(self::API."/service-requests/{$id}/reject", ['reason' => 'ওখানে লাইন নেই'])->assertOk()->assertJsonPath('data.invoice.status', 'cancelled')->assertJsonPath('data.order.status', 'cancelled');
        $this->assertEquals(500, $customer->refresh()->balance);
    }

    public function test_customer_edits_only_the_secondary_mobile(): void
    {
        $customer = $this->customer();
        $this->actingAs($customer, 'customer');
        $save = fn (array $data) => $this->postJson('/api/v1/customer/alt-mobile', $data);
        $save(['mobile' => '01711000001'])->assertUnprocessable();
        $save(['mobile' => '123'])->assertUnprocessable();
        $save(['mobile' => '+88 01911-222333', 'name' => 'অন্য নাম'])->assertOk()->assertJsonPath('data.user.alt_mobile', '01911222333');
        $this->assertSame(['01911222333', 'করিম'], [$customer->refresh()->alt_mobile, $customer->name]);
        $this->portalLogin('000001', '01911222333')->assertUnprocessable(); // পাসওয়ার্ড শুধু মূল নম্বর

        // SMS চালু: নতুন নম্বরে কোড লাগে
        Setting::put('sms', 'driver', 'bulksmsbd');
        Setting::put('sms', 'api_key', 'x', true);
        $sent = [];
        Http::fake(function ($request) use (&$sent) {
            $sent[] = $request['message'];

            return Http::response(['response_code' => 202, 'message_id' => 'M1']);
        });
        $this->assertTrue(SmsSettings::live());
        $this->actingAs($customer, 'customer');
        $save(['mobile' => '01911222444'])->assertOk()->assertJsonPath('data.code_sent', true);
        $this->assertSame('01911222333', $customer->refresh()->alt_mobile);
        $save(['mobile' => '01911222444', 'code' => '000000'])->assertUnprocessable();
        preg_match('/\d{6}/', end($sent), $m);
        $save(['mobile' => '01911222444', 'code' => $m[0]])->assertOk();
        $this->assertSame('01911222444', $customer->refresh()->alt_mobile);
    }
}
