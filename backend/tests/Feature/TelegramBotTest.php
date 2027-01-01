<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\Telegram;
use App\Modules\Notification\Services\TelegramBot;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Telegram এ লেখা কমান্ডের উত্তর (webhook) — শুধু অনুমোদিত chat, শুধু দেখার কমান্ড */
class TelegramBotTest extends TestCase
{
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Http::preventStrayRequests();
        $this->storage = sys_get_temp_dir().'/smartisp-bot-test-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->storage.'/app');
        $this->app->useStoragePath($this->storage);
        Setting::put(Telegram::GROUP, 'telegram_bot_token', '123:abcdefghijklmnopqrstuvwx', encrypted: true);
        Setting::put(Telegram::GROUP, 'telegram_chat_id', '42');
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['branch_id' => null]);
        $admin->syncRoles('super_admin');

        return $admin;
    }

    public function test_the_owner_turns_commands_on_and_telegram_gets_the_secret_url(): void
    {
        $this->actingAs($this->admin());
        $this->putJson('/api/v1/studio/telegram/webhook', ['enabled' => true])->assertOk()->assertJsonPath('data.webhook', true);

        $secret = TelegramBot::secret();
        $this->assertNotNull($secret);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/setWebhook')
            && $request['url'] === TelegramBot::url($secret) && $request['secret_token'] === $secret);
        $this->getJson('/api/v1/studio/telegram')->assertOk()->assertJsonPath('data.webhook', true);
        $this->assertNotSame($secret, Setting::where('group', Telegram::GROUP)->where('key', TelegramBot::SECRET)->value('value')); // এনক্রিপ্টেড
    }

    public function test_only_the_right_secret_reaches_the_bot(): void
    {
        $this->app->make(TelegramBot::class)->enable();
        $secret = TelegramBot::secret();
        $update = ['message' => ['chat' => ['id' => 42], 'text' => '/status']];

        $this->postJson('/api/v1/telegram/wrong-secret', $update)->assertNotFound();
        $this->postJson("/api/v1/telegram/{$secret}", $update)->assertNotFound(); // হেডার ছাড়া
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $secret)
            ->postJson("/api/v1/telegram/{$secret}", $update)->assertNoContent();
        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage') && str_contains($request['text'], 'সার্ভার'));
    }

    public function test_an_unknown_chat_gets_no_answer(): void
    {
        $bot = $this->app->make(TelegramBot::class);
        $bot->handle(['message' => ['chat' => ['id' => 999], 'text' => '/collection']]);
        Http::assertNothingSent();

        Setting::put(Telegram::GROUP, TelegramBot::EXTRA, '999, -1001');
        $bot->handle(['message' => ['chat' => ['id' => -1001], 'text' => '/collection']]);
        Http::assertSent(fn ($request) => str_contains($request['text'], 'এই মাসে'));
    }

    public function test_commands_answer_with_what_the_owner_asked_for(): void
    {
        $bot = $this->app->make(TelegramBot::class);
        $this->assertStringContainsString('কোনো খোলা অ্যালার্ট নেই', $bot->answer('alerts'));

        Alert::create(['key' => 'server:disk:C', 'type' => 'disk', 'severity' => Alert::CRITICAL, 'message' => 'ডিস্ক ভরে গেছে',
            'opened_at' => now(), 'last_seen_at' => now()]);
        $this->assertStringContainsString('ডিস্ক ভরে গেছে', $bot->answer('alerts'));
        $this->assertStringContainsString('গুরুতর 1', $bot->answer('status'));
        $this->assertStringContainsString('পাওয়া যায়নি', $bot->answer('customer', '000999'));
        $this->assertStringContainsString('সিরিয়াল লিখুন', $bot->answer('onu'));
        $this->assertStringContainsString('/status', $bot->answer('hello'));
    }

    public function test_customer_reply_carries_speed_and_onu_signal(): void
    {
        $branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $package = Package::create(['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 10000,
            'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        $customer = Customer::create(['branch_id' => $branch->id, 'code' => '000068', 'name' => 'করিম', 'mobile' => '01711000001', 'address' => 'ঢাকা', 'status' => 'active']);
        $service = CustomerService::create(['customer_id' => $customer->id, 'package_id' => $package->id, 'username' => 'karim',
            'password' => 'pw1', 'connection_type' => 'pppoe', 'status' => 'active', 'start_date' => '2026-12-10', 'expiry_at' => '2027-01-10']);
        $olt = NetworkDevice::create(['type' => 'olt', 'name' => 'OLT-1', 'host' => '10.0.0.9', 'community' => 'public', 'profile' => 'huawei_gpon']);
        Onu::create(['network_device_id' => $olt->id, 'customer_service_id' => $service->id, 'serial' => 'HWTC0000AA01',
            'ident' => '0/1/0:0', 'snmp_index' => 4194312448, 'port' => 'GPON 0/1/0', 'status' => 'online', 'rx_power' => -21.34]);

        $reply = $this->app->make(TelegramBot::class)->answer('customer', $customer->code);
        $this->assertStringContainsString('20/10 Mbps', $reply);
        $this->assertStringContainsString('HWTC0000AA01', $reply);
        $this->assertStringContainsString('-21.34 dBm (ভালো)', $reply);
        $this->assertStringNotContainsString('📡 এখন', $reply, 'রাউটার বাছা নেই — লাইভ গতির লাইনটা বাদ যায়');
    }
}
