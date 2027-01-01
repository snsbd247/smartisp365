<?php

namespace Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Models\SmsBatch;
use App\Modules\Notification\Models\SmsTemplate;
use App\Modules\Package\Models\Package;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketCategory;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** ধাপ ৪: SMS, অটো SMS, OTP, পোর্টাল, নোটিশ, নোটিফিকেশন, দৈনিক সারাংশ */
class SmsPortalTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private const KEY = 'SECRETKEY1234567890';

    private Branch $branch;

    private Zone $zone;

    private Area $area;

    private Package $package;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        Setting::put('company', 'name', 'Smart Net');
        Setting::put('company', 'hotline', '09610000000');
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $this->zone = Zone::create(['branch_id' => $this->branch->id, 'name' => 'উত্তরা']);
        $this->area = Area::create(['zone_id' => $this->zone->id, 'name' => 'সেক্টর ১০']);
        $this->package = Package::create(['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000,
            'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        $this->admin = $this->actingAsRole('admin');
    }

    private function actingAsRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function customer(string $name, string $mobile, ?Area $area = null, array $service = []): Customer
    {
        $area ??= $this->area;
        $id = $this->postJson(self::API.'/customers', ['name' => $name, 'mobile' => $mobile, 'address' => 'ঢাকা', 'branch_id' => $area->zone->branch_id,
            'zone_id' => $area->zone_id, 'area_id' => $area->id])->assertCreated()->json('data.id');
        $this->postJson(self::API."/customers/{$id}/services", $service + ['package_id' => $this->package->id, 'username' => 'u'.$mobile,
            'password' => 'pppsecret', 'start_date' => today()->toDateString(), 'first_bill' => 'full'])->assertCreated();

        return Customer::findOrFail($id);
    }

    private function useBulkSmsBd(): void
    {
        $this->putJson(self::API.'/sms-settings', ['driver' => 'bulksmsbd', 'api_key' => self::KEY, 'sender_id' => '8809617', 'expiry_reminder_days' => 3])->assertOk();
    }

    /** BulkSMSBD এর মতো সফল উত্তর; পাঠানো বার্তাগুলো $sent এ */
    private function fakeProvider(array &$sent): void
    {
        Http::fake(function (HttpRequest $request) use (&$sent) {
            if (! str_contains($request->url(), 'bulksmsbd.net')) {
                return null;
            }
            if (str_contains($request->url(), 'getBalanceApi')) {
                return Http::response(['response_code' => 202, 'balance' => 512.75]);
            }
            $sent[] = ['to' => $request['number'], 'message' => $request['message'], 'key' => $request['api_key']];

            return Http::response(['response_code' => 202, 'message_id' => 'M'.count($sent), 'success_message' => 'SMS Submitted Successfully']);
        });
    }

    public function test_settings_gateways_and_templates(): void
    {
        // শুরুতে টেস্ট মোড: আসলে যায় না, লগে test
        $this->getJson(self::API.'/sms-settings')->assertOk()->assertJsonPath('data.live', false)->assertJsonPath('data.has_key', false);
        $this->postJson(self::API.'/sms-settings/test', ['to' => '01711111111'])->assertOk()->assertJsonPath('data.status', 'test');
        $this->assertSame(['8801711111111', 'test'], [NotificationLog::sole()->to, NotificationLog::sole()->status]);
        $this->postJson(self::API.'/sms-settings/test', ['to' => '12345'])->assertUnprocessable();

        // key ছাড়া প্রোভাইডার নয়; key এনক্রিপ্টেড থাকে, API তে ফেরত আসে না
        $this->putJson(self::API.'/sms-settings', ['driver' => 'bulksmsbd', 'expiry_reminder_days' => 3])->assertUnprocessable()->assertJsonValidationErrors('api_key');
        $this->useBulkSmsBd();
        $raw = DB::table('settings')->where('group', 'sms')->where('key', 'api_key')->value('value');
        $this->assertStringNotContainsString(self::KEY, (string) $raw);
        $this->assertStringNotContainsString(self::KEY, $this->getJson(self::API.'/sms-settings')->assertJsonPath('data.has_key', true)->getContent());

        $sent = [];
        $this->fakeProvider($sent);
        $this->postJson(self::API.'/sms-settings/test', ['to' => '+8801811111111', 'body' => 'হ্যালো'])->assertOk()->assertJsonPath('data.status', 'sent');
        $this->assertSame([['to' => '8801811111111', 'message' => 'হ্যালো', 'key' => self::KEY]], $sent);
        $this->getJson(self::API.'/sms-settings/balance')->assertOk()->assertJsonPath('data.balance', '512.75');

        // সংযোগের এররে পুরো URL থাকে — API key লগে যাবে না
        // (Http::fake এর সব callback প্রতি অনুরোধে চলে, তাই শুধু BulkSMSBD এর জন্য)
        Http::fake(fn (HttpRequest $r) => str_contains($r->url(), 'bulksmsbd') ? throw new ConnectionException('cURL error 28 for '.$r->url()) : null);
        $this->postJson(self::API.'/sms-settings/test', ['to' => '01911111111'])->assertUnprocessable();
        $failed = NotificationLog::latest('id')->first();
        $this->assertSame('failed', $failed->status);
        $this->assertStringNotContainsString(self::KEY, (string) $failed->error);

        // নিজের API: URL এ {চলক}, উত্তরে নির্দিষ্ট লেখা থাকলে সফল; নতুন ঠিকানায় আগের key নিজে থেকে যায় না
        $custom = ['driver' => 'custom', 'custom_url' => 'https://sms.example.com/send?key={api_key}&to={to}&text={message}',
            'custom_method' => 'GET', 'custom_success' => 'Ok', 'expiry_reminder_days' => 3];
        $this->putJson(self::API.'/sms-settings', $custom)->assertUnprocessable()->assertJsonValidationErrors('api_key');
        $this->putJson(self::API.'/sms-settings', $custom + ['api_key' => self::KEY])->assertOk();
        $this->putJson(self::API.'/sms-settings', $custom)->assertOk();
        $this->putJson(self::API.'/sms-settings', ['custom_url' => 'https://evil.example.com/?k={api_key}'] + $custom)->assertUnprocessable();
        Http::fake(['sms.example.com/*' => Http::response('Ok: SMS Sent')]);
        $this->postJson(self::API.'/sms-settings/test', ['to' => '01611111111', 'body' => 'a b'])->assertOk()->assertJsonPath('data.status', 'sent');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://sms.example.com/send?key='.self::KEY.'&to=8801611111111&text=a%20b');

        // WhatsApp Cloud API: সাধারণ text, আর টেমপ্লেটের নাম দিলে approved টেমপ্লেট
        $wa = ['driver' => 'whatsapp', 'expiry_reminder_days' => 3];
        $this->putJson(self::API.'/sms-settings', $wa)->assertUnprocessable()->assertJsonValidationErrors('whatsapp_phone_id');
        $this->putJson(self::API.'/sms-settings', $wa + ['whatsapp_phone_id' => '1234567890', 'api_key' => self::KEY])->assertOk();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $this->postJson(self::API.'/sms-settings/test', ['to' => '01511111111', 'body' => 'বকেয়া ৪০০'])->assertOk()->assertJsonPath('data.status', 'sent');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://graph.facebook.com/v21.0/1234567890/messages'
            && $r->hasHeader('Authorization', 'Bearer '.self::KEY)
            && $r['to'] === '8801511111111' && $r['type'] === 'text' && $r['text']['body'] === 'বকেয়া ৪০০');
        $this->assertSame(['whatsapp', 'wamid.1'], [NotificationLog::latest('id')->first()->provider, NotificationLog::latest('id')->first()->provider_message_id]);
        $this->getJson(self::API.'/sms-settings/balance')->assertUnprocessable(); // Cloud API তে ব্যালেন্স নেই
        $this->putJson(self::API.'/sms-settings', $wa + ['whatsapp_phone_id' => '1234567890', 'whatsapp_template' => 'bill_due', 'whatsapp_lang' => 'bn'])->assertOk();
        $this->postJson(self::API.'/sms-settings/test', ['to' => '01511111111', 'body' => 'মেয়াদ শেষ'])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => $r['type'] === 'template' && $r['template']['name'] === 'bill_due'
            && $r['template']['language']['code'] === 'bn'
            && $r['template']['components'][0]['parameters'][0]['text'] === 'মেয়াদ শেষ');
        $this->useBulkSmsBd();

        // টেমপ্লেট: ৮টা অটো; OTP বন্ধ বা {otp} ছাড়া নয়; অটো টেমপ্লেট মোছা যায় না
        $templates = $this->getJson(self::API.'/sms/templates')->assertOk()->json('data');
        $this->assertCount(13, $templates);
        $otp = SmsTemplate::where('key', 'otp')->first();
        $this->putJson(self::API."/sms-templates/{$otp->id}", ['is_active' => false])->assertUnprocessable();
        $this->putJson(self::API."/sms-templates/{$otp->id}", ['body' => 'কোড নেই'])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->deleteJson(self::API."/sms-templates/{$otp->id}")->assertStatus(409);
        $id = $this->postJson(self::API.'/sms-templates', ['name' => 'ঈদ', 'body' => 'ঈদ মোবারক {name}'])->assertCreated()->json('data.id');
        $this->deleteJson(self::API."/sms-templates/{$id}")->assertOk();

        // অনুমতি: সাপোর্ট লগ দেখে, পাঠাতে পারে না; সেটিংস শুধু settings.manage
        $this->actingAsRole('support', ['branch_id' => $this->branch->id]);
        $this->getJson(self::API.'/sms/logs')->assertOk();
        $this->postJson(self::API.'/sms/send', ['mode' => 'numbers', 'numbers' => '01711111111', 'body' => 'x'])->assertForbidden();
        $this->getJson(self::API.'/sms-settings')->assertForbidden();
    }

    public function test_delivery_report_webhook_and_poll(): void
    {
        $sent = [];
        $this->useBulkSmsBd();
        $this->fakeProvider($sent);
        $url = $this->getJson(self::API.'/sms-settings')->assertOk()->json('data.dlr_url');
        $this->assertStringContainsString('/api/v1/sms/dlr/', (string) $url);
        $path = '/api/v1/sms/dlr/'.substr((string) $url, strrpos((string) $url, '/') + 1);

        // প্রোভাইডারে জমা হলে status sent, ফোনে পৌঁছানোর খবর আসেনি
        $this->postJson(self::API.'/sms-settings/test', ['to' => '01711111111'])->assertOk();
        $first = NotificationLog::latest('id')->first();
        $this->assertSame(['sent', 'M1'], [$first->status, $first->provider_message_id]);

        // টোকেন না মিললে কিছুই বদলায় না
        $this->postJson('/api/v1/sms/dlr/wrong-token', ['message_id' => 'M1', 'status' => 'Delivered'])->assertStatus(401);
        $this->assertSame('sent', $first->fresh()->status);

        // প্রোভাইডার জানাল পৌঁছেছে
        $this->postJson($path, ['message_id' => 'M1', 'status' => 'Delivered'])->assertOk()->assertJsonPath('data.updated', 1);
        $this->assertSame('delivered', $first->fresh()->status);
        $this->assertNotNull($first->fresh()->delivered_at);

        // একসাথে কয়েকটা; অজানা id বাদ; পৌঁছায়নি হলে কারণসহ failed
        $this->postJson(self::API.'/sms-settings/test', ['to' => '01811111111'])->assertOk();
        $second = NotificationLog::latest('id')->first();
        $this->postJson($path, ['reports' => [
            ['message_id' => 'M2', 'status' => 'Failed', 'reason' => 'Blocked number'],
            ['message_id' => 'নেই', 'status' => 'Delivered'],
            ['status' => 'Delivered'],
        ]])->assertOk()->assertJsonPath('data.updated', 1);
        $this->assertSame('failed', $second->fresh()->status);
        $this->assertStringContainsString('ফোনে পৌঁছায়নি', (string) $second->fresh()->error);

        // লগ ও বাল্কের তালিকায় নতুন অবস্থা
        $this->getJson(self::API.'/sms/logs?filter[status]=delivered')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::API.'/sms/summary')->assertOk()->assertJsonPath('data.today.delivered.count', 1);

        // প্রোভাইডারকে জিজ্ঞেস করে জানা (sms.net.bd): request id দিয়ে রিপোর্ট
        $this->putJson(self::API.'/sms-settings', ['driver' => 'smsnetbd', 'api_key' => self::KEY, 'sender_id' => '8809617', 'expiry_reminder_days' => 3])->assertOk();
        Http::fake(function (HttpRequest $request) {
            if (str_contains($request->url(), 'report/request/R1')) {
                return Http::response(['error' => 0, 'data' => ['recipients' => [['number' => '8801911111111', 'status' => 'Delivered']]]]);
            }

            return str_contains($request->url(), 'sms.net.bd') ? Http::response(['error' => '0', 'data' => ['request_id' => 'R1']]) : null;
        });
        $this->postJson(self::API.'/sms-settings/test', ['to' => '01911111111'])->assertOk();
        $third = NotificationLog::latest('id')->first();
        $this->assertSame(['smsnetbd', 'R1'], [$third->provider, $third->provider_message_id]);
        $this->artisan('sms:delivery')->assertSuccessful();
        $this->assertSame('delivered', $third->fresh()->status);
    }

    public function test_auto_sms_from_billing_tickets_and_reminders(): void
    {
        $customer = $this->customer('Karim', '01711111111', null, ['first_bill' => 'none', 'expiry_date' => '2026-12-20', 'grace_days' => 0]);
        $service = CustomerService::where('customer_id', $customer->id)->sole();
        $this->assertSame(0, NotificationLog::count()); // নতুন কানেকশনে SMS নয়

        // মেয়াদ শেষের ৫ দিন আগে অটো বিল → SMS
        $this->travelTo(Carbon::parse('2026-12-15 09:00:00'));
        $this->artisan('billing:run');
        $bill = NotificationLog::where('template_key', 'bill_created')->sole();
        $this->assertSame('test', $bill->status); // টেস্ট মোড
        $this->assertStringContainsString('৳1,000', $bill->body);
        $this->assertStringContainsString('Smart Net', $bill->body);

        // রিমাইন্ডার: একই মেয়াদে একবারই
        $this->travelTo(Carbon::parse('2026-12-18 10:00:00'));
        $this->artisan('sms:reminders');
        $this->artisan('sms:reminders');
        $reminder = NotificationLog::where('template_key', 'expiry_reminder')->sole();
        $this->assertStringContainsString('20-12-2026', $reminder->body);
        $this->assertSame('2026-12-20', (string) $service->refresh()->expiry_reminded_for);

        // বকেয়ায় বন্ধ → SMS; টাকা দিলে পেমেন্ট ও আবার চালুর SMS
        $this->travelTo(Carbon::parse('2026-12-21 01:00:00'));
        $this->artisan('billing:run');
        $this->assertSame(1, NotificationLog::where('template_key', 'service_suspended')->count());
        $this->postJson(self::API."/customers/{$customer->id}/payments", ['amount' => 1000, 'method' => 'cash'])->assertCreated();
        $paid = NotificationLog::where('template_key', 'payment_received')->sole();
        $this->assertStringContainsString('বকেয়া ৳0', $paid->body);
        $this->assertSame(1, NotificationLog::where('template_key', 'service_reactivated')->count());

        // হাতে বন্ধ করলে "বকেয়ায় বন্ধ" SMS যায় না
        $this->putJson(self::API."/services/{$service->id}/status", ['status' => 'suspended'])->assertOk();
        $this->assertSame(1, NotificationLog::where('template_key', 'service_suspended')->count());

        // টেমপ্লেট বন্ধ থাকলে SMS নয়; টিকেটের SMS ডিফল্ট বন্ধ
        SmsTemplate::where('key', 'payment_received')->update(['is_active' => false]);
        $this->postJson(self::API."/customers/{$customer->id}/payments", ['amount' => 100, 'method' => 'cash'])->assertCreated();
        $this->assertSame(1, NotificationLog::where('template_key', 'payment_received')->count());
        $this->postJson(self::API.'/tickets', ['customer_id' => $customer->id, 'subject' => 'স্পিড কম'])->assertCreated();
        $this->assertSame(0, NotificationLog::where('template_key', 'ticket_created')->count());
        SmsTemplate::where('key', 'ticket_created')->update(['is_active' => true]);
        $this->postJson(self::API.'/tickets', ['customer_id' => $customer->id, 'subject' => 'লাইন নেই'])->assertCreated();
        $this->assertStringContainsString('TK000002', NotificationLog::where('template_key', 'ticket_created')->sole()->body);
    }

    public function test_bulk_sms_and_logs(): void
    {
        $other = Area::create(['zone_id' => Zone::create(['branch_id' => $this->branch->id, 'name' => 'মিরপুর'])->id, 'name' => 'সেক্টর ২']);
        $a = $this->customer('Karim', '01711111111');
        $b = $this->customer('Rahim', '01811111111');
        $c = $this->customer('Salam', '01911111111', $other);
        $left = $this->customer('Gone', '01611111111');
        $left->forceFill(['status' => 'left'])->save();

        $preview = $this->postJson(self::API.'/sms/preview', ['mode' => 'customers', 'filter' => ['area_id' => $this->area->id],
            'body' => 'প্রিয় {name}, বকেয়া ৳{due}'])->assertOk();
        $this->assertSame(2, $preview->json('data.count')); // ছেড়ে যাওয়া বাদ
        $this->assertStringContainsString('বকেয়া ৳1,000', $preview->json('data.sample'));

        $sent = [];
        $this->useBulkSmsBd();
        $this->fakeProvider($sent);
        $batchId = $this->postJson(self::API.'/sms/send', ['mode' => 'customers', 'filter' => ['area_id' => $this->area->id], 'body' => 'প্রিয় {name}, বকেয়া ৳{due}'])
            ->assertOk()->assertJsonPath('data.count', 2)->json('data.batch_id');
        $batch = SmsBatch::findOrFail($batchId);
        $this->assertSame(['done', 2, 2, 0], [$batch->status, $batch->total, $batch->sent, $batch->failed]); // sync queue
        $this->assertEqualsCanonicalizing(['প্রিয় Karim, বকেয়া ৳1,000', 'প্রিয় Rahim, বকেয়া ৳1,000'], array_column($sent, 'message'));
        $this->getJson('/api/v1/studio/notifications')->assertOk(); // নিজের কাজের খবর নিজেকে নয়
        $this->assertSame(0, $this->admin->notifications()->count());
        $this->postJson(self::API."/sms/batches/{$batchId}/cancel")->assertStatus(409);

        // নম্বরে; ভুল নম্বর থাকলে কিছুই যায় না
        $this->postJson(self::API.'/sms/send', ['mode' => 'numbers', 'numbers' => '01711111111, 123', 'body' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('numbers');
        $this->postJson(self::API.'/sms/send', ['mode' => 'numbers', 'numbers' => "01711111111\n01711111111,01511111111", 'body' => 'নোটিশ'])
            ->assertOk()->assertJsonPath('data.count', 2);
        // একজন কাস্টমারকে (প্রোফাইল থেকে)
        $this->postJson(self::API.'/sms/send', ['mode' => 'customer', 'customer_id' => $c->id, 'body' => '{name} ভাই, ধন্যবাদ'])->assertOk();
        $this->assertSame('Salam ভাই, ধন্যবাদ', NotificationLog::where('customer_id', $c->id)->latest('id')->first()->body);

        $this->getJson(self::API.'/sms/logs?filter[customer_id]='.$a->id)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::API.'/sms/summary')->assertOk()->assertJsonPath('data.today.sent.count', 5)->assertJsonPath('data.live', true);
        $this->getJson(self::API.'/sms/batches')->assertOk()->assertJsonPath('meta.total', 2);

        // অন্য জোনে সীমিত ম্যানেজার শুধু নিজের এলাকার কাস্টমারের SMS দেখে
        $limited = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('manager');
        $limited->scopes()->create(['scope_type' => 'zone', 'scope_id' => $other->zone_id]);
        $this->actingAs($limited, 'web');
        $logs = $this->getJson(self::API.'/sms/logs')->assertOk()->json('data');
        $this->assertSame([$c->id], array_values(array_unique(array_filter(array_column(array_column($logs, 'customer'), 'id')))));
        $this->assertSame(1, $this->postJson(self::API.'/sms/preview', ['mode' => 'customers', 'filter' => [], 'body' => 'x'])->json('data.count'));
        unset($b);
    }

    public function test_otp_login_and_mobile_verification(): void
    {
        $customer = $this->customer('Karim', '01711111111');
        $origin = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

        // টেস্ট মোডে OTP নেই
        $this->getJson('/api/v1/customer/auth/options')->assertOk()->assertJsonPath('data.otp', false);
        $this->postJson('/api/v1/customer/auth/otp', ['login' => $customer->code], $origin)->assertStatus(409);
        $this->postJson(self::API."/customers/{$customer->id}/mobile-otp")->assertStatus(409);

        $sent = [];
        $this->useBulkSmsBd();
        $this->fakeProvider($sent);
        $this->getJson('/api/v1/customer/auth/options')->assertJsonPath('data.otp', true);
        $this->postJson('/api/v1/customer/auth/otp', ['login' => '01711111111'], $origin)->assertOk()->assertJsonPath('data.to', '01******111');
        preg_match('/\d{6}/', end($sent)['message'], $m);
        $code = $m[0];
        $this->assertStringNotContainsString($code, NotificationLog::where('template_key', 'otp')->latest('id')->first()->body); // লগে কোড নেই
        $this->assertStringNotContainsString($code, (string) DB::table('otp_codes')->value('code_hash'));
        $this->postJson('/api/v1/customer/auth/otp', ['login' => '01711111111'], $origin)->assertStatus(429); // ১ মিনিটে একবার

        $this->postJson('/api/v1/customer/auth/otp/login', ['login' => '01711111111', 'code' => $code === '111111' ? '222222' : '111111'], $origin)
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/customer/auth/otp/login', ['login' => '01711111111', 'code' => $code], $origin)->assertOk()
            ->assertJsonPath('data.code', $customer->code)->assertJsonPath('data.has_password', false);
        $this->getJson('/api/v1/customer/auth/me')->assertOk();
        $this->postJson('/api/v1/customer/auth/otp/login', ['login' => '01711111111', 'code' => $code], $origin)->assertUnprocessable(); // একবারই চলে
        // পাসওয়ার্ড ছিল না — বর্তমান পাসওয়ার্ড ছাড়াই নতুন দেওয়া যায়
        $this->putJson('/api/v1/customer/auth/password', ['password' => 'newpass1', 'password_confirmation' => 'newpass1'], $origin)->assertOk();
        $this->assertNotNull($customer->refresh()->portal_password);

        // Studio থেকে মোবাইল যাচাই; নম্বর বদলালে আবার যাচাই
        $this->actingAs($this->admin, 'web');
        $this->travel(2)->minutes();
        $this->postJson(self::API."/customers/{$customer->id}/mobile-otp")->assertOk();
        preg_match('/\d{6}/', end($sent)['message'], $m);
        $this->postJson(self::API."/customers/{$customer->id}/mobile-verify", ['code' => $m[0]])->assertOk();
        $this->assertNotNull($customer->refresh()->mobile_verified_at);
        $this->getJson(self::API."/customers/{$customer->id}")->assertJsonPath('data.mobile_verified_at', $customer->mobile_verified_at->toIso8601String());
        $this->putJson(self::API."/customers/{$customer->id}", ['name' => 'Karim', 'mobile' => '01722222222', 'address' => 'ঢাকা',
            'branch_id' => $this->branch->id, 'zone_id' => $this->zone->id, 'area_id' => $this->area->id])->assertOk();
        $this->assertNull($customer->refresh()->mobile_verified_at);
    }

    public function test_portal_home_bills_and_tickets(): void
    {
        $karim = $this->customer('Karim', '01711111111');
        $rahim = $this->customer('Rahim', '01811111111');
        $this->postJson(self::API."/customers/{$karim->id}/payments", ['amount' => 400, 'method' => 'cash'])->assertCreated();
        $plus = Package::create(['name' => 'Home 40', 'connection_type' => 'pppoe', 'download_kbps' => 40000, 'upload_kbps' => 40000,
            'price' => 1500, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active', 'is_public' => true]);

        // নোটিশ: এই এলাকার, অন্য জোনের, সবার জন্য স্ক্রল, মেয়াদ শেষ, রিসেলারের
        $other = Zone::create(['branch_id' => $this->branch->id, 'name' => 'মিরপুর']);
        $this->postJson(self::API.'/portal-notices', ['title' => 'সেক্টর ১০ এ কাজ চলছে', 'type' => 'notice', 'panel' => 'portal', 'area_id' => $this->area->id])->assertCreated();
        $this->postJson(self::API.'/portal-notices', ['title' => 'মিরপুরে লাইন বন্ধ', 'type' => 'notice', 'panel' => 'portal', 'zone_id' => $other->id])->assertCreated();
        $this->postJson(self::API.'/portal-notices', ['title' => 'ঈদ মোবারক', 'type' => 'marquee', 'panel' => 'both'])->assertCreated();
        $this->postJson(self::API.'/portal-notices', ['title' => 'পুরোনো', 'type' => 'notice', 'panel' => 'portal', 'ends_at' => '2026-12-01'])->assertCreated();
        $this->postJson(self::API.'/portal-notices', ['title' => 'রিসেলারদের জন্য', 'type' => 'notice', 'panel' => 'reseller'])->assertCreated();
        $this->postJson(self::API.'/media-servers', ['name' => 'Movie BD', 'url' => 'http://10.10.10.10', 'type' => 'movie'])->assertCreated();
        $this->postJson(self::API.'/media-servers', ['name' => 'Bad', 'url' => 'javascript:alert(1)', 'type' => 'movie'])->assertUnprocessable();
        $this->assertSame($this->branch->id, DB::table('portal_notices')->where('title', 'মিরপুরে লাইন বন্ধ')->value('branch_id'));

        $this->actingAs($karim, 'customer');
        $home = $this->getJson('/api/v1/customer/home')->assertOk();
        $this->assertSame(600.0, (float) $home->json('data.balance'));
        $this->assertSame('Home 20', $home->json('data.services.0.package.name'));
        $this->assertSame(['সেক্টর ১০ এ কাজ চলছে'], array_column($home->json('data.notices'), 'title'));
        $this->assertSame(['ঈদ মোবারক'], $home->json('data.marquee'));
        $this->assertSame('Movie BD', $home->json('data.media.0.name'));

        // বিল, রসিদ, লেজার — শুধু নিজের
        $invoice = Invoice::where('customer_id', $karim->id)->sole();
        $this->getJson('/api/v1/customer/invoices')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.due', 600);
        $this->getJson("/api/v1/customer/invoices/{$invoice->id}")->assertOk()->assertJsonPath('data.payments.0.amount', 400);
        $this->getJson('/api/v1/customer/invoices/'.Invoice::where('customer_id', $rahim->id)->value('id'))->assertNotFound();
        $payment = $this->getJson('/api/v1/customer/payments')->assertOk()->assertJsonPath('meta.total', 1)->json('data.0.id');
        $this->getJson("/api/v1/customer/payments/{$payment}")->assertOk()->assertJsonPath('data.amount', 400);
        $this->getJson('/api/v1/customer/ledger')->assertOk()->assertJsonPath('meta.total', 2);

        // অভিযোগ: ধরন বাধ্যতামূলক, প্যাকেজের ধরন তালিকায় নেই
        $options = $this->getJson('/api/v1/customer/tickets/options')->assertOk()->json('data');
        $this->assertNotContains('প্যাকেজ পরিবর্তন', array_column($options['categories'], 'name'));
        $this->postJson('/api/v1/customer/tickets', ['description' => 'নেট নেই'])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $category = TicketCategory::where('name', 'ইন্টারনেট নেই')->first();
        $ticket = $this->postJson('/api/v1/customer/tickets', ['category_id' => $category->id, 'description' => 'সকাল থেকে নেট নেই'])->assertCreated()
            ->assertJsonPath('data.source', 'portal')->assertJsonPath('data.priority', 'high')->assertJsonPath('data.timeline.0.by.name', 'Karim')->json('data.id');
        $this->postJson("/api/v1/customer/tickets/{$ticket}/rating", ['rating' => 5])->assertStatus(409); // সমাধানের আগে নয়

        // অফিস: ভেতরের নোট কাস্টমার দেখে না; সমাধান
        $this->actingAs($this->admin, 'web');
        $this->postJson(self::API."/tickets/{$ticket}/comments", ['body' => 'গোপন নোট', 'internal' => 1])->assertCreated();
        $this->postJson(self::API."/tickets/{$ticket}/comments", ['body' => 'টেকনিশিয়ান আসছে', 'internal' => 0])->assertCreated();
        $this->postJson(self::API."/tickets/{$ticket}/status", ['status' => 'resolved', 'note' => 'ঠিক করা হয়েছে'])->assertOk();

        $this->actingAs($karim, 'customer');
        $bodies = array_column(array_filter($this->getJson("/api/v1/customer/tickets/{$ticket}")->assertOk()->json('data.timeline'), fn ($i) => $i['kind'] === 'comment'), 'body');
        $this->assertSame(['টেকনিশিয়ান আসছে'], array_values($bodies));
        $this->postJson("/api/v1/customer/tickets/{$ticket}/rating", ['rating' => 5, 'note' => 'দারুণ'])->assertOk()->assertJsonPath('data.rating', 5);
        $this->postJson("/api/v1/customer/tickets/{$ticket}/reopen", [])->assertUnprocessable();
        $this->postJson("/api/v1/customer/tickets/{$ticket}/reopen", ['note' => 'আবার নেই'])->assertOk()->assertJsonPath('data.status', 'open');
        $this->getJson('/api/v1/customer/tickets/'.Ticket::create(['customer_id' => $rahim->id, 'subject' => 'x', 'sla_due_at' => now()])->id)->assertNotFound();

        // অনুরোধ CustomerPortalTest এ
        $this->assertSame([$plus->id], array_column($this->getJson('/api/v1/customer/requests/options')->assertOk()->json('data.packages'), 'id'));

        // পোর্টাল বন্ধ করলে আর ঢোকা যায় না
        $karim->forceFill(['portal_enabled' => false])->save();
        $this->getJson('/api/v1/customer/home')->assertForbidden();
    }

    public function test_user_notifications_and_reseller_notices(): void
    {
        $customer = $this->customer('Karim', '01711111111');
        $tech = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('technician');
        $ticket = $this->postJson(self::API.'/tickets', ['customer_id' => $customer->id, 'subject' => 'লাইন নেই', 'assigned_to' => $tech->id])->assertCreated()->json('data.id');

        $this->actingAs($tech, 'web');
        $list = $this->getJson('/api/v1/staff/notifications')->assertOk()->assertJsonPath('meta.unread', 1);
        $this->assertSame("/staff/tickets/{$ticket}", $list->json('data.0.link'));
        $this->postJson('/api/v1/staff/notifications/read', ['id' => $list->json('data.0.id')])->assertOk()->assertJsonPath('data.unread', 0);

        // কাস্টমার পোর্টাল থেকে উত্তর দিলে দায়িত্বে থাকা টেকনিশিয়ান জানে
        $this->travel(5)->minutes();
        $this->app['auth']->forgetGuards(); // আসল অনুরোধে কাস্টমারের সাথে অফিসের লগইন থাকে না
        $this->actingAs($customer->refresh(), 'customer');
        $this->postJson("/api/v1/customer/tickets/{$ticket}/comments", ['body' => 'এখনো নেই'])->assertCreated();
        $this->actingAs($tech, 'web');
        $this->getJson('/api/v1/staff/notifications')->assertJsonPath('meta.unread', 1)->assertJsonPath('data.0.kind', 'ticket_reply');

        // মওকুফের অনুরোধ → যিনি অনুমোদন দিতে পারেন (এডমিন) জানেন; সিদ্ধান্ত → অনুরোধকারী জানেন
        $invoice = Invoice::where('customer_id', $customer->id)->sole();
        $manager = $this->actingAsRole('manager', ['branch_id' => $this->branch->id]);
        $this->postJson(self::API."/billing/invoices/{$invoice->id}/waive", ['amount' => 600, 'reason' => 'লাইন বন্ধ ছিল'])->assertStatus(202);
        $this->assertSame('approval_requested', $this->admin->notifications()->sole()->data['kind']);
        $approval = DB::table('approval_requests')->value('id');
        $this->actingAs($this->admin, 'web');
        $this->postJson(self::API."/approvals/{$approval}/reject", ['note' => 'না'])->assertOk();
        $this->assertSame('approval_rejected', $manager->notifications()->sole()->data['kind']);
        $this->getJson('/api/v1/studio/notifications')->assertOk()->assertJsonPath('meta.unread', 1);
        $this->postJson('/api/v1/studio/notifications/read')->assertOk()->assertJsonPath('data.unread', 0);

        // রিসেলার প্যানেলের নোটিশ
        $this->postJson(self::API.'/portal-notices', ['title' => 'রিসেলারদের জন্য', 'type' => 'notice', 'panel' => 'reseller'])->assertCreated();
        $this->postJson(self::API.'/portal-notices', ['title' => 'শুধু কাস্টমার', 'type' => 'notice', 'panel' => 'portal'])->assertCreated();
        $reseller = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('reseller');
        $reseller->reseller()->create(['branch_id' => $this->branch->id, 'name' => 'R1', 'mobile' => '01555555555', 'status' => 'active']);
        $this->actingAs($reseller, 'web');
        $this->assertSame(['রিসেলারদের জন্য'], array_column($this->getJson('/api/v1/reseller/notices')->assertOk()->json('data.notices'), 'title'));
    }

    public function test_daily_summary_on_telegram(): void
    {
        Setting::put('notification', 'telegram_bot_token', '123:abcdefghijklmnopqrstuvwx', encrypted: true);
        Setting::put('notification', 'telegram_chat_id', '-100123');
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $customer = $this->customer('Karim', '01711111111');
        $this->postJson(self::API."/customers/{$customer->id}/payments", ['amount' => 1000, 'method' => 'cash'])->assertCreated();

        $this->artisan('telegram:daily-summary'); // সময় হয়নি (২১:০০)
        Http::assertNothingSent();
        $this->travelTo(Carbon::parse('2026-12-10 21:05:00'));
        $this->artisan('telegram:daily-summary');
        $this->artisan('telegram:daily-summary'); // দিনে একবার
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r['text'], 'আজ কালেকশন: ৳1,000 (1টি)') && str_contains($r['text'], 'নতুন কাস্টমার: 1'));

        $this->putJson(self::API.'/telegram/summary', ['daily_summary' => false, 'daily_summary_time' => '20:00'])->assertOk();
        $this->travelTo(Carbon::parse('2026-12-11 21:05:00'));
        $this->artisan('telegram:daily-summary');
        Http::assertSentCount(1);
    }
}
