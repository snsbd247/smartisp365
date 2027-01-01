<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Branch;
use App\Modules\Customer\Models\Customer;
use App\Modules\Notification\Models\CustomerAppDevice;
use App\Modules\Notification\Services\CustomerNotifier;
use App\Modules\Notification\Services\PushNotifier;
use App\Modules\Support\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** কাস্টমার অ্যাপের push notification */
class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/customer/devices';

    private const ORIGIN = ['Origin' => 'http://localhost'];

    private const TOKEN = 'ExponentPushToken[abc123]';

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->branch = Branch::create(['name' => 'ঢাকা', 'code' => 'DHK']);
    }

    private function customer(string $code = 'C1'): Customer
    {
        return Customer::create(['code' => $code, 'name' => 'করিম', 'mobile' => '01711000001', 'branch_id' => $this->branch->id, 'status' => 'active', 'portal_enabled' => true]);
    }

    private function device(Customer $customer, string $token = self::TOKEN): CustomerAppDevice
    {
        return CustomerAppDevice::create(['customer_id' => $customer->id, 'token' => $token]);
    }

    private function fakeExpo(array $tickets, int $status = 200): void
    {
        Http::fake(['exp.host/*' => Http::response(['data' => $tickets], $status)]);
    }

    public function test_the_same_token_stays_in_one_row(): void
    {
        $customer = $this->customer();
        $this->postJson(self::API, ['token' => self::TOKEN], self::ORIGIN)->assertUnauthorized();

        $this->actingAs($customer, 'customer');
        $this->postJson(self::API, ['token' => self::TOKEN], self::ORIGIN)->assertOk();
        $this->postJson(self::API, ['token' => self::TOKEN, 'app_version' => '1.1'], self::ORIGIN)->assertOk();
        $this->postJson(self::API, ['token' => 'abc'], self::ORIGIN)->assertStatus(422);

        $this->assertSame(1, CustomerAppDevice::count());
        $device = CustomerAppDevice::first();
        $this->assertSame([$customer->id, 'android', '1.1'], [$device->customer_id, $device->platform, $device->app_version]);
        $this->assertNotNull($device->last_seen_at);
    }

    public function test_a_customer_can_only_remove_their_own_device(): void
    {
        $owner = $this->customer();
        $this->device($owner);

        $this->actingAs($this->customer('C2'), 'customer');
        $this->deleteJson(self::API, ['token' => self::TOKEN], self::ORIGIN)->assertOk();
        $this->assertSame(1, CustomerAppDevice::count());

        $this->actingAs($owner, 'customer');
        $this->deleteJson(self::API, ['token' => self::TOKEN], self::ORIGIN)->assertOk();
        $this->assertSame(0, CustomerAppDevice::count());
    }

    public function test_it_posts_once_and_counts_the_devices(): void
    {
        $customer = $this->customer();
        $this->fakeExpo([['status' => 'ok'], ['status' => 'ok']]);
        $this->assertSame(0, app(PushNotifier::class)->toCustomer($customer->id, 'a', 'b'));
        Http::assertNothingSent();

        $this->device($customer);
        $this->device($customer, 'ExpoPushToken[two]');
        $this->assertSame(2, app(PushNotifier::class)->toCustomer($customer->id, 'শিরোনাম', 'লেখা', ['type' => 'x']));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://exp.host/--/api/v2/push/send'
            && $request[0] === ['to' => self::TOKEN, 'title' => 'শিরোনাম', 'body' => 'লেখা', 'sound' => 'default', 'channelId' => 'default', 'data' => ['type' => 'x']]);
    }

    public function test_an_unregistered_device_is_removed(): void
    {
        $customer = $this->customer();
        $this->device($customer);
        $this->device($customer, 'ExpoPushToken[two]');
        $this->fakeExpo([['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']], ['status' => 'ok']]);

        $this->assertSame(1, app(PushNotifier::class)->toCustomer($customer->id, 'a', 'b'));
        $this->assertSame(['ExpoPushToken[two]'], CustomerAppDevice::pluck('token')->all());
    }

    public function test_a_failing_push_server_never_throws(): void
    {
        $customer = $this->customer();
        $this->device($customer);
        Http::fake(['exp.host/*' => Http::sequence()->push([], 500)->pushFailedConnection()]);

        $this->assertSame(0, app(PushNotifier::class)->toCustomer($customer->id, 'a', 'b'));
        $this->assertSame(0, app(PushNotifier::class)->toCustomer($customer->id, 'a', 'b'));
        $this->assertSame(1, CustomerAppDevice::count());
    }

    public function test_customer_events_reach_the_app_after_commit(): void
    {
        $customer = $this->customer();
        $this->device($customer);
        $this->fakeExpo([['status' => 'ok']]);
        $ticket = (new Ticket)->forceFill(['customer_id' => $customer->id, 'number' => 'TK000001']);

        DB::transaction(function () use ($ticket) {
            app(CustomerNotifier::class)->ticket($ticket, 'ticket_resolved');
            Http::assertNothingSent();
        });
        Http::assertSent(fn ($request) => $request[0]['data'] === ['type' => 'ticket_resolved'] && str_contains($request[0]['body'], 'TK000001'));

        // ইমপোর্টের মতো নীরব কাজে push ও যায় না
        CustomerNotifier::muted(fn () => app(CustomerNotifier::class)->ticket($ticket, 'ticket_resolved'));
        Http::assertSentCount(1);
    }
}
