<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Field\Models\ConnectionRequest;
use App\Modules\Field\Models\Outage;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Network\Models\Router;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;
use App\Modules\Package\Models\Package;
use App\Modules\Support\Models\Ticket;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** ধাপ ১১: আবেদন → সার্ভে → অনুমোদন → ইনস্টল, ওয়ার্ক অর্ডার, লাইনের সমস্যার নোটিশ, NOC */
class FieldTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private Branch $branch;

    private Area $area;

    private Package $package;

    private User $admin;

    private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-12-20 10:00:00'));
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $zone = Zone::create(['branch_id' => $this->branch->id, 'name' => 'উত্তরা']);
        $this->area = Area::create(['zone_id' => $zone->id, 'name' => 'সেক্টর ১০']);
        $this->package = Package::create(['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000,
            'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active', 'is_public' => true]);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->tech = User::factory()->create(['branch_id' => $this->branch->id, 'name' => 'Tarek'])->assignRole('technician');
        $this->actingAs($this->admin, 'web');
    }

    private function customer(string $name, string $mobile, array $extra = [], array $service = []): Customer
    {
        $id = $this->postJson(self::API.'/customers', $extra + ['name' => $name, 'mobile' => $mobile, 'address' => 'ঢাকা', 'branch_id' => $this->branch->id,
            'zone_id' => $this->area->zone_id, 'area_id' => $this->area->id])->assertCreated()->json('data.id');
        $this->postJson(self::API."/customers/{$id}/services", $service + ['package_id' => $this->package->id, 'username' => 'u'.$mobile, 'password' => 'secret1',
            'start_date' => today()->toDateString(), 'first_bill' => 'full'])->assertCreated();

        return Customer::findOrFail($id);
    }

    private function liveSms(): void
    {
        Setting::put('sms', 'driver', 'custom');
        Setting::put('sms', 'custom_url', 'https://sms.example.com/send?to={to}&msg={message}');
        Http::fake(['sms.example.com/*' => Http::response('OK')]);
    }

    public function test_website_request_to_running_connection(): void
    {
        auth('web')->logout();
        $this->app['auth']->forgetGuards();
        $form = ['name' => 'Rahim', 'mobile' => '+8801712345678', 'address' => 'বাড়ি ৫, রোড ৩', 'zone_id' => $this->area->zone_id, 'area_id' => $this->area->id, 'package_id' => $this->package->id];
        $this->getJson('/api/v1/public/connection-options')->assertOk()->assertJsonPath('data.form', true)->assertJsonPath('data.packages.0.name', 'Home 20')->assertJsonPath('data.areas.0.name', 'সেক্টর ১০');
        $this->postJson('/api/v1/public/connection-requests', ['name' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['mobile', 'address']);
        $this->postJson('/api/v1/public/connection-requests', $form + ['website' => 'http://spam'])->assertCreated();
        $this->assertSame(0, ConnectionRequest::count()); // বট
        $this->postJson('/api/v1/public/connection-requests', $form)->assertCreated()->assertJsonPath('data.number', 'CR000001');
        $this->postJson('/api/v1/public/connection-requests', $form)->assertOk()->assertJsonPath('data.duplicate', true)->assertJsonPath('data.number', null);
        $request = ConnectionRequest::sole();
        $this->assertSame(['01712345678', 'website', $this->branch->id, 'new'], [$request->mobile, $request->source, $request->branch_id, $request->status]);
        $this->assertSame('request_received', NotificationLog::sole()->template_key);
        $this->assertSame('connection_request', $this->admin->notifications()->first()->data['kind']);

        // সার্ভে
        $this->actingAs($this->admin, 'web');
        $url = self::API."/connection-requests/{$request->id}";
        $this->getJson(self::API.'/connection-requests')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("{$url}/schedule", ['type' => 'installation'])->assertStatus(409);
        $order = $this->postJson("{$url}/schedule", ['type' => 'survey', 'assigned_to' => $this->tech->id, 'scheduled_at' => '2026-12-20 15:00:00'])->assertCreated()
            ->assertJsonPath('data.status', 'survey')->assertJsonPath('data.orders.0.assignee.name', 'Tarek')->json('data.orders.0.id');
        $this->postJson("{$url}/schedule", ['type' => 'survey'])->assertStatus(409);

        $this->actingAs($this->tech, 'web');
        $this->getJson('/api/v1/staff/work-orders')->assertOk()->assertJsonPath('data.0.contact_mobile', '01712345678');
        $this->postJson("/api/v1/staff/work-orders/{$order}/complete", ['note' => 'দেখেছি', 'feasible' => true])->assertStatus(409); // আগে পৌঁছাতে হবে
        $this->postJson("/api/v1/staff/work-orders/{$order}/checkin", ['lat' => 23.8759, 'lng' => 90.3795, 'accuracy' => 12.4])->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->postJson("/api/v1/staff/work-orders/{$order}/complete", ['note' => 'দেখেছি'])->assertUnprocessable()->assertJsonValidationErrors('feasible');
        $this->postJson("/api/v1/staff/work-orders/{$order}/complete", ['note' => 'কাছেই বক্স আছে', 'feasible' => true, 'cable_m' => 80, 'point' => 'JB-12'])->assertOk()->assertJsonPath('data.status', 'completed');

        // অনুমোদন → কাস্টমার, তারপর ইনস্টল
        $this->actingAs($this->admin, 'web');
        $this->getJson($url)->assertOk()->assertJsonPath('data.survey.cable_m', 80)->assertJsonPath('data.survey.feasible', true)->assertJsonPath('data.lat', 23.8759);
        $this->getJson(self::API.'/field/counts')->assertJsonPath('data.surveyed', 1);
        $customerId = $this->postJson("{$url}/approve", ['area_id' => $this->area->id])->assertOk()->assertJsonPath('data.status', 'approved')->json('data.customer.id');
        $customer = Customer::findOrFail($customerId);
        $this->assertSame(['Rahim', 'pending', $this->area->id, 23.8759], [$customer->name, $customer->status, $customer->area_id, (float) $customer->lat]);
        $this->postJson("{$url}/approve", [])->assertStatus(409);
        $install = $this->postJson("{$url}/schedule", ['type' => 'installation', 'assigned_to' => $this->tech->id])->assertCreated()->assertJsonPath('data.status', 'installing')->json('data.orders.1.id');

        // মালামাল: নিজের হাতের স্টক থেকে
        $cable = Product::create(['name' => 'Drop Cable', 'unit' => 'মিটার', 'track_serial' => false]);
        app(StockService::class)->add(StockService::technicianWarehouse($this->tech), $cable, 200, 'opening', [], 5);
        $this->actingAs($this->tech, 'web');
        $this->postJson("/api/v1/staff/work-orders/{$install}/checkin")->assertOk()->assertJsonPath('data.no_gps', true);
        $this->postJson("/api/v1/staff/work-orders/{$install}/materials", ['items' => [['product_id' => $cable->id, 'quantity' => 85]]])->assertOk()
            ->assertJsonPath('data.materials.0.product', 'Drop Cable')->assertJsonPath('data.materials.0.quantity', 85);
        $this->assertSame([$install, $customerId], [StockMovement::where('type', 'install')->sole()->work_order_id, StockMovement::where('type', 'install')->sole()->customer_id]);
        $photo = $this->post("/api/v1/staff/work-orders/{$install}/photos", ['files' => [UploadedFile::fake()->image('box.jpg', 30, 30)]], ['Accept' => 'application/json'])
            ->assertOk()->json('data.photos.0.id');
        $this->get("/api/v1/staff/work-order-photos/{$photo}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringNotContainsString('JFIF', (string) Storage::disk('local')->get(Storage::disk('local')->allFiles('work-orders')[0]));
        // SMS চালু নেই → OTP ছাড়াই শেষ, কিন্তু লেখা থাকে
        $this->postJson("/api/v1/staff/work-orders/{$install}/complete", ['note' => 'লাইন চালু', 'signal' => -21.5])->assertOk()->assertJsonPath('data.otp_skip', 'SMS চালু নেই')
            ->assertJsonPath('data.result.signal', -21.5);
        $this->assertSame('completed', $request->fresh()->status);

        // অন্যের কাজ দেখা যায় না
        $this->actingAs(User::factory()->create(['branch_id' => $this->branch->id])->assignRole('technician'), 'web');
        $this->getJson("/api/v1/staff/work-orders/{$install}")->assertNotFound();
        $this->get("/api/v1/staff/work-order-photos/{$photo}")->assertNotFound();
    }

    public function test_reject_reopen_link_existing_customer_and_finish(): void
    {
        $karim = $this->customer('Karim', '01711111111');
        $url = self::API.'/connection-requests';
        $id = $this->postJson($url, ['name' => 'Karim', 'mobile' => '01711111111', 'address' => 'দোকান', 'branch_id' => $this->branch->id, 'source' => 'office'])->assertCreated()
            ->assertJsonPath('data.source', 'office')->json('data.id');
        $this->getJson("{$url}/{$id}")->assertJsonPath('data.same_mobile.customers.0.code', $karim->code);
        $survey = $this->postJson("{$url}/{$id}/schedule", ['type' => 'survey', 'assigned_to' => $this->tech->id])->json('data.orders.0.id');
        $this->postJson("{$url}/{$id}/reject", [])->assertUnprocessable();
        $this->postJson("{$url}/{$id}/reject", ['reason' => 'বক্স নেই'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame('cancelled', WorkOrder::find($survey)->status);
        $this->postJson("{$url}/{$id}/schedule", ['type' => 'survey'])->assertStatus(409);
        $this->postJson("{$url}/{$id}/reopen")->assertOk()->assertJsonPath('data.status', 'new')->assertJsonPath('data.reject_reason', null);
        $this->postJson("{$url}/{$id}/finish")->assertStatus(409);
        $this->postJson("{$url}/{$id}/approve", ['customer_id' => $karim->id])->assertOk()->assertJsonPath('data.customer.code', $karim->code);
        $this->assertSame(1, Customer::count());
        $this->postJson("{$url}/{$id}/finish")->assertOk()->assertJsonPath('data.status', 'completed');

        // স্টাফ অ্যাপ থেকে আবেদন: নিজেরগুলো দেখে
        $this->actingAs($this->tech, 'web');
        $this->postJson('/api/v1/staff/connection-requests', ['name' => 'Salma', 'mobile' => '01811111111', 'address' => 'রোড ৪'])->assertCreated()->assertJsonPath('data.source', 'staff');
        // ব্রাঞ্চ একটাই হলে না দিলেও সেটাই ধরা হয়
        $this->assertSame(Branch::value('id'), ConnectionRequest::withoutGlobalScopes()->where('mobile', '01811111111')->value('branch_id'));
        $this->getJson('/api/v1/staff/connection-requests')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Salma');
        $this->getJson($url)->assertForbidden();

        // অনুমতি ও ব্রাঞ্চের সীমা
        $other = Branch::create(['code' => 'B2', 'name' => 'Branch 2']);
        $this->actingAs(User::factory()->create(['branch_id' => $other->id])->assignRole('manager'), 'web');
        $this->getJson($url.'?filter[status]=all')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("{$url}/{$id}")->assertNotFound();
        $this->actingAs(User::factory()->create()->assignRole('accountant'), 'web');
        $this->getJson($url)->assertForbidden();
    }

    public function test_repair_order_with_customer_otp_and_ticket(): void
    {
        $this->liveSms();
        $karim = $this->customer('Karim', '01711111111', ['lat' => 23.8759, 'lng' => 90.3795]);
        $ticket = $this->postJson(self::API.'/tickets', ['customer_id' => $karim->id, 'subject' => 'লাইন নেই'])->assertCreated()->json('data.id');
        $order = $this->postJson(self::API.'/work-orders', ['type' => 'repair', 'ticket_id' => $ticket, 'assigned_to' => $this->tech->id, 'is_urgent' => true])->assertCreated()
            ->assertJsonPath('data.title', 'লাইন নেই')->assertJsonPath('data.customer.code', $karim->code)->assertJsonPath('data.otp_state', 'required')->json('data.id');
        $this->postJson(self::API.'/work-orders', ['type' => 'survey'])->assertUnprocessable();
        $this->postJson(self::API.'/work-orders', ['type' => 'installation'])->assertUnprocessable()->assertJsonValidationErrors('customer_id');

        $staff = "/api/v1/staff/work-orders/{$order}";
        $this->actingAs($this->tech, 'web');
        // প্রথমবার গিয়ে পাওয়া যায়নি
        $this->postJson("{$staff}/failed", ['reason' => 'বাসায় কেউ নেই'])->assertOk()->assertJsonPath('data.failed_visits', 1);
        // ১ কিমি দূর থেকে check-in → চিহ্নিত
        $this->postJson("{$staff}/checkin", ['lat' => 23.8849, 'lng' => 90.3795, 'accuracy' => 10])->assertOk()->assertJsonPath('data.far', true);
        $this->assertEqualsWithDelta(1000, WorkOrder::find($order)->checkin_distance, 10);
        $this->assertSame('in_progress', Ticket::find($ticket)->status);
        $this->postJson("{$staff}/checkin")->assertStatus(409);

        $this->postJson("{$staff}/complete", ['note' => 'তার জোড়া'])->assertUnprocessable()->assertJsonValidationErrors('otp');
        $this->postJson("{$staff}/otp")->assertOk();
        $log = NotificationLog::where('template_key', 'otp')->sole();
        $this->assertStringContainsString('******', $log->body);
        $this->assertSame('8801711111111', $log->to);
        $sent = '';
        Http::assertSent(function ($request) use (&$sent) {
            preg_match('/\b(\d{6})\b/', urldecode($request->url()), $m);
            $sent = $m[1] ?? $sent;

            return true;
        });
        $this->postJson("{$staff}/complete", ['note' => 'তার জোড়া', 'otp' => $sent === '000000' ? '111111' : '000000'])->assertUnprocessable()->assertJsonValidationErrors('otp');
        $this->postJson("{$staff}/complete", ['note' => 'তার জোড়া দেওয়া হয়েছে', 'otp' => $sent])->assertOk()->assertJsonPath('data.otp', 'verified');
        $this->assertSame('resolved', Ticket::find($ticket)->status);

        // অফিস: আবার খোলা, অফিস থেকে শেষ, রিপোর্ট
        $this->actingAs($this->admin, 'web');
        $this->assertSame('work_order', $this->admin->notifications()->latest()->first()->data['kind']);
        $url = self::API."/work-orders/{$order}";
        $this->getJson(self::API.'/work-orders/report')->assertOk()->assertJsonPath('data.0.name', 'Tarek')->assertJsonPath('data.0.done', 1)->assertJsonPath('data.0.far', 1)->assertJsonPath('data.0.failed_visits', 1);
        $this->postJson("{$url}/reopen", ['reason' => 'আবার গেছে'])->assertOk()->assertJsonPath('data.status', 'open')->assertJsonPath('data.otp_state', 'required');
        $this->putJson($url, ['scheduled_at' => '2026-12-19 10:00:00'])->assertOk()->assertJsonPath('data.overdue', true);
        $this->getJson(self::API.'/work-orders?filter[overdue]=1')->assertJsonCount(1, 'data');
        $this->postJson("{$url}/complete", ['note' => 'ফোনে ঠিক হয়েছে'])->assertOk()->assertJsonPath('data.otp_skip', 'অফিস থেকে শেষ করা');
        $this->postJson("{$url}/cancel", ['reason' => 'x'])->assertStatus(409);
        $this->postJson("{$url}/note", ['note' => 'কাস্টমার খুশি'])->assertOk();

        // দায়িত্ব দেওয়া যায় না: অন্য ব্রাঞ্চের স্টাফ
        $stranger = User::factory()->create(['branch_id' => Branch::create(['code' => 'B2', 'name' => 'B2'])->id])->assignRole('technician');
        $this->postJson("{$url}/reopen", ['reason' => 'x'])->assertOk();
        $this->postJson("{$url}/assign", ['assigned_to' => $stranger->id])->assertUnprocessable();
    }

    public function test_outage_reaches_only_affected_customers(): void
    {
        $olt = NetworkDevice::create(['type' => 'olt', 'name' => 'OLT-1', 'host' => '10.0.0.2', 'community' => 'x', 'is_active' => true]);
        $a = $this->customer('A', '01711111111');
        $b = $this->customer('B', '01711111112');
        $this->customer('C', '01711111113', ['zone_id' => null, 'area_id' => null]);
        foreach ([[$a, '0/1'], [$b, '0/2']] as $i => [$c, $port]) {
            Onu::create(['network_device_id' => $olt->id, 'ident' => "ONU{$i}", 'snmp_index' => (string) $i, 'port' => $port, 'customer_service_id' => $c->services()->first()->id, 'status' => 'online']);
        }
        $url = self::API.'/outages';
        $this->getJson("{$url}/options")->assertOk()->assertJsonPath('data.olts.0.ports.0', ['port' => '0/1', 'customers' => 1]);
        $this->postJson("{$url}/preview", ['scope_type' => 'pon', 'scope' => ['id' => $olt->id, 'port' => '0/1']])->assertOk()->assertJsonPath('data.count', 1)->assertJsonPath('data.label', 'OLT-1 0/1');
        $this->postJson("{$url}/preview", ['scope_type' => 'device', 'scope' => ['id' => $olt->id]])->assertJsonPath('data.count', 2);
        $this->postJson("{$url}/preview", ['scope_type' => 'branch', 'scope' => ['id' => $this->branch->id]])->assertJsonPath('data.count', 3);
        $this->postJson("{$url}/preview", ['scope_type' => 'area', 'scope' => ['id' => 999]])->assertUnprocessable();
        $this->postJson($url, ['kind' => 'fault', 'title' => 'খালি', 'scope_type' => 'pon', 'scope' => ['id' => $olt->id, 'port' => '9/9']])->assertUnprocessable();

        $id = $this->postJson($url, ['kind' => 'fault', 'title' => 'ফাইবার কাটা', 'message' => 'কাজ চলছে', 'scope_type' => 'pon', 'scope' => ['id' => $olt->id, 'port' => '0/1'],
            'expected_at' => '2026-12-20 14:00:00', 'sms' => 'প্রিয় {name}, লাইনে সমস্যা, কাজ চলছে'])->assertCreated()->assertJsonPath('data.affected', 1)->json('data.id');
        $this->assertSame('প্রিয় A, লাইনে সমস্যা, কাজ চলছে', NotificationLog::whereNotNull('batch_id')->sole()->body);
        $this->getJson(self::API.'/noc')->assertOk()->assertJsonPath('data.outages.0.title', 'ফাইবার কাটা')->assertJsonPath('data.devices.0.name', 'OLT-1');
        $this->getJson("{$url}/{$id}")->assertJsonPath('data.customers.0.name', 'A');

        // ম্যাপে: জায়গা বসানো কাস্টমারই বিন্দু হয়ে আসে
        $a->update(['lat' => 23.78, 'lng' => 90.41]);
        $this->getJson("{$url}/map")->assertOk()->assertJsonPath('data.total', 1)->assertJsonCount(1, 'data.points')
            ->assertJsonPath('data.points.0.name', 'A')->assertJsonPath('data.points.0.outages.0', $id)->assertJsonPath('data.outages.0.id', $id);

        $portal = fn (Customer $c) => $this->actingAs($c, 'customer')->getJson('/api/v1/customer/home');
        $portal($a)->assertOk()->assertJsonPath('data.outages.0.title', 'ফাইবার কাটা');
        $portal($b)->assertOk()->assertJsonCount(0, 'data.outages');

        $this->actingAs($this->admin, 'web');
        $this->postJson("{$url}/{$id}/resolve", ['resolution' => 'জোড়া দেওয়া', 'sms' => 'লাইন ঠিক হয়েছে'])->assertOk();
        $this->postJson("{$url}/{$id}/resolve")->assertStatus(409);
        $this->assertSame(2, NotificationLog::whereNotNull('batch_id')->count());
        $portal($a)->assertJsonCount(0, 'data.outages');
        $this->getJson("{$url}/map")->assertOk()->assertJsonCount(0, 'data.outages')->assertJsonCount(0, 'data.points');
        $this->assertNotNull(Outage::find($id)->resolved_by);
    }

    public function test_noc_hides_what_user_cannot_see_and_samples_history(): void
    {
        $router = Router::create(['name' => 'Core', 'host' => '10.0.0.1', 'username' => 'api', 'password' => 'x', 'mode' => 'monitor', 'is_active' => true]);
        $this->customer('A', '01711111111', [], ['router_id' => $router->id]);
        $this->customer('B', '01711111112', [], ['router_id' => $router->id]);
        DB::table('customer_services')->where('username', 'u01711111111')->update(['is_online' => true]);
        $this->artisan('noc:sample')->assertSuccessful();
        $this->getJson(self::API.'/noc')->assertOk()->assertJsonPath('data.customers', ['online' => 1, 'offline' => 1])->assertJsonPath('data.history.0.1', 1)
            ->assertJsonPath('data.routers.0.name', 'Core')->assertJsonMissing(['password' => 'x'])->assertJsonPath('data.tickets.active', 0);
        $support = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('support');
        $this->actingAs($support, 'web');
        $this->getJson(self::API.'/noc')->assertOk()->assertJsonPath('data.server', null)->assertJsonPath('data.backup', null)->assertJsonPath('data.history.0.1', 1);
        $this->actingAs(User::factory()->create()->assignRole('accountant'), 'web');
        $this->getJson(self::API.'/noc')->assertForbidden();
        $this->travel(31)->days();
        $this->artisan('noc:sample')->assertSuccessful();
        $this->assertSame(2, DB::table('noc_samples')->count());
    }

    public function test_field_settings(): void
    {
        $this->putJson(self::API.'/field/settings', ['website_form' => false, 'otp' => false, 'photo_required' => true, 'checkin_radius' => 300, 'resolve_ticket' => false])->assertOk();
        $this->postJson('/api/v1/public/connection-requests', ['name' => 'R', 'mobile' => '01712345678', 'address' => 'x'])->assertStatus(409);
        $order = $this->postJson(self::API.'/work-orders', ['type' => 'other', 'title' => 'খুঁটি দেখা', 'contact_name' => 'Local', 'address' => 'রোড ১', 'area_id' => $this->area->id, 'assigned_to' => $this->tech->id])
            ->assertCreated()->assertJsonPath('data.otp_state', 'off')->json('data.id');
        $this->actingAs($this->tech, 'web');
        $this->postJson("/api/v1/staff/work-orders/{$order}/checkin")->assertOk();
        $this->postJson("/api/v1/staff/work-orders/{$order}/complete", ['note' => 'দেখেছি'])->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->postJson("/api/v1/staff/work-orders/{$order}/materials", ['items' => [['product_id' => 1, 'quantity' => 1]]])->assertStatus(409);
    }
}
