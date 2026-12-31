<?php

namespace Tests\Feature;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Monitoring\Models\ServerMetric;
use App\Modules\Monitoring\Services\HealthMonitor;
use App\Modules\Monitoring\Support\DatabaseWatch;
use App\Modules\Monitoring\Support\Probe;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Services\AlertCenter;
use App\Modules\Notification\Services\AlertEscalation;
use App\Modules\Notification\Services\Telegram;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PDOException;
use RuntimeException;
use Tests\TestCase;

/** ফেজ ১ ধাপ ৪: সার্ভার হেলথ ও অ্যালার্ট। সার্ভারের মাপ নকল (FakeProbe), Telegram নকল। */
class HealthTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private FakeProbe $probe;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Http::preventStrayRequests();
        $this->travelTo(now()->startOfSecond());

        // আসল storage এর telegram.enc ও database-down.json ছোঁয়া যাবে না
        $this->storage = sys_get_temp_dir().'/smartisp-health-test-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->storage.'/app');
        File::ensureDirectoryExists($this->storage.'/framework');
        $this->app->useStoragePath($this->storage);
        $this->app->instance(Probe::class, $this->probe = new FakeProbe);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    /** পরপর $times বার চেক, প্রতিবার ৫ মিনিট পর */
    private function runChecks(int $times = 1): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->travel(5)->minutes();
            $this->app->make(HealthMonitor::class)->run();
        }
    }

    private function telegram(int $status = 200): void
    {
        Setting::put('notification', 'telegram_bot_token', '123:abcdefghijklmnopqrstuvwx', encrypted: true);
        Setting::put('notification', 'telegram_chat_id', '42');
        Http::fake(['api.telegram.org/*' => fn () => Http::response(['ok' => $this->probe->internet], $this->probe->internet ? $status : 500)]);
    }

    /** @return list<string> */
    private function sent(): array
    {
        return Http::recorded(fn ($request, $response) => $response->successful())->map(fn ($pair) => $pair[0]['text'])->values()->all();
    }

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create()->assignRole($role);
        $this->actingAs($user, 'web');

        return $user;
    }

    // ── চেক ও অ্যালার্ট ────────────────────────────────────

    public function test_healthy_server_raises_nothing(): void
    {
        $this->telegram();
        $this->runChecks(3);

        $this->assertSame(0, Alert::count());
        $this->assertSame([], $this->sent());
        $this->assertSame(3, ServerMetric::count());
        $this->assertSame([20, 50], [ServerMetric::first()->cpu_percent, ServerMetric::first()->memory_percent]);
    }

    public function test_disk_alert_is_sent_once_escalates_and_resolves_with_margin(): void
    {
        $this->telegram();
        $this->probe->disk = 81;
        $this->runChecks(3);
        $alert = Alert::sole();
        $this->assertSame(['server:disk:F:', 'warning', 'open'], [$alert->key, $alert->severity, $alert->status]);
        $this->assertCount(1, $this->sent());

        $this->probe->disk = 92;
        $this->runChecks(2);
        $this->assertSame('critical', $alert->fresh()->severity);
        $this->assertCount(2, $this->sent());

        $this->probe->disk = 78; // ৮০ এর নিচে, কিন্তু ৩% মার্জিনের ভেতরে
        $this->runChecks();
        $this->assertSame('open', $alert->fresh()->status);

        $this->probe->disk = 70;
        $this->runChecks(2);
        $this->assertSame('resolved', $alert->fresh()->status);
        $this->assertCount(3, $this->sent());
        $this->assertStringContainsString('✅ ঠিক হয়েছে', $this->sent()[2]);
        $this->assertSame(1, Alert::count());
    }

    public function test_short_cpu_spike_is_ignored_but_sustained_load_alerts(): void
    {
        $this->probe->cpu = 99;
        $this->runChecks(2);
        $this->probe->cpu = 10;
        $this->runChecks();
        $this->probe->cpu = 99;
        $this->runChecks(2);
        $this->assertSame(0, Alert::count());
        $this->runChecks();
        $this->assertSame('server:cpu', Alert::sole()->key);
    }

    public function test_alerts_during_internet_outage_are_delivered_afterwards(): void
    {
        $this->telegram();
        $this->probe->internet = false;
        $this->probe->disk = 95;
        $this->runChecks(3);
        $this->assertSame([], $this->sent());
        $this->assertSame(2, Alert::active()->whereNull('notified_at')->count());

        $this->probe->internet = true;
        $this->runChecks(2);
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('🔴 ডিস্ক F: 95%', $this->sent()[0]);
        $this->assertStringContainsString('সমস্যা হয়েছিল, এখন ঠিক আছে: সার্ভার থেকে ইন্টারনেটে', $this->sent()[0]);
    }

    public function test_critical_alert_is_repeated_daily_until_acknowledged(): void
    {
        $this->telegram();
        $center = $this->app->make(AlertCenter::class);
        $alert = $center->raise('x', 'disk', 'critical', 'পূর্ণ');
        $center->flush();
        $this->travel(23)->hours();
        $center->flush();
        $this->assertCount(1, $this->sent());
        $this->travel(2)->hours();
        $center->flush();
        $this->assertCount(2, $this->sent());
        $this->assertStringContainsString('এখনো ঠিক হয়নি', $this->sent()[1]);

        $alert->refresh()->update(['status' => 'acknowledged']);
        $this->travel(3)->days();
        $center->flush();
        $this->assertCount(2, $this->sent());
    }

    public function test_owner_picks_which_alerts_are_sent(): void
    {
        $this->telegram();
        // কোডে যত ধরনের অ্যালার্ট আছে সব কোনো না কোনো ভাগে থাকতে হবে, না হলে বন্ধ করা যায় না
        $known = array_merge(...array_values(AlertCenter::EVENTS));
        foreach (File::allFiles(app_path('Modules')) as $file) {
            preg_match_all("/->raise\\((?:\"[^\"]*\"|'[^']*'|\\\$\\w+|\\\$this->alertKey\\(\\\$ticket\\)), '(\\w+)'/", $file->getContents(), $m);
            $this->assertSame([], array_diff($m[1], $known), $file->getFilename());
        }

        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin, 'web');
        $this->getJson('/api/v1/studio/telegram')->assertOk()->assertJsonPath('data.muted', [])->assertJsonPath('data.events', array_keys(AlertCenter::EVENTS));
        $this->putJson('/api/v1/studio/telegram/events', ['muted' => ['signal', 'nope']])->assertStatus(422);
        $this->putJson('/api/v1/studio/telegram/events', ['muted' => ['signal']])->assertOk()->assertJsonPath('data.muted', ['signal']);

        $center = $this->app->make(AlertCenter::class);
        $center->raise('a', 'onu_low_signal', 'warning', 'সিগন্যাল খারাপ');
        $center->raise('b', 'disk', 'critical', 'ডিস্ক পূর্ণ');
        $center->flush();
        $this->assertCount(1, $this->sent());
        $this->assertStringNotContainsString('সিগন্যাল', $this->sent()[0]);
        $this->assertSame(2, Alert::active()->count()); // Studio তে ঠিকই থাকে

        $this->putJson('/api/v1/studio/telegram/events', ['muted' => []])->assertOk();
        $center->flush();
        $this->assertStringContainsString('সিগন্যাল খারাপ', $this->sent()[1]);
    }

    public function test_one_broken_check_does_not_stop_the_others_or_close_alerts(): void
    {
        $this->probe->disk = 95;
        $this->runChecks();
        $this->probe->broken = true;
        $this->runChecks();

        $levels = collect(ServerMetric::latest('id')->first()->results)->pluck('level', 'type');
        $this->assertSame(['unknown', 'unknown', 'unknown', 'ok'], [$levels['cpu'], $levels['memory'], $levels['disk'], $levels['web']]);
        $this->assertSame('open', Alert::sole()->status);
    }

    public function test_web_clock_queue_and_failed_jobs(): void
    {
        $this->probe->webError = 'HTTP 500';
        $this->probe->offset = 75.0;
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subHour()->timestamp, 'created_at' => 0]);
        DB::table('failed_jobs')->insert(['uuid' => 'a', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
        $this->runChecks(2);

        $alerts = Alert::pluck('severity', 'key')->all();
        ksort($alerts);
        $this->assertSame(['server:clock' => 'critical', 'server:failed_jobs' => 'warning', 'server:queue' => 'warning', 'server:web' => 'critical'], $alerts);
        $this->assertStringContainsString('75.0 সেকেন্ড পিছিয়ে', Alert::firstWhere('key', 'server:clock')->message);
        $this->assertStringContainsString('HTTP 500', Alert::firstWhere('key', 'server:web')->message);
    }

    public function test_downtime_is_reported_when_the_server_returns(): void
    {
        $this->telegram();
        $this->runChecks();
        $this->travel(2)->hours();
        $this->runChecks(2);

        $alert = Alert::sole();
        $this->assertSame(['server_down', 'resolved'], [$alert->type, $alert->status]);
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('বন্ধ ছিল', $this->sent()[0]);
    }

    public function test_old_metrics_and_alerts_are_pruned(): void
    {
        $this->probe->disk = 95;
        $this->runChecks();
        $this->probe->disk = 10;
        $this->runChecks();
        $this->travel(181)->days();
        $this->runChecks();
        $this->assertSame(1, ServerMetric::count());
        $this->assertSame(0, Alert::where('type', 'disk')->count());
    }

    // ── ডাটাবেস বন্ধ ───────────────────────────────────────

    public function test_database_outage_is_sent_without_the_database_and_recorded_later(): void
    {
        $this->telegram();
        $this->app->make(Telegram::class)->syncFile();
        $this->assertStringNotContainsString('abcdefghijkl', File::get($this->storage.'/app/telegram.enc'));
        $down = new PDOException('SQLSTATE[HY000] [2002] No connection could be made');

        // ডাটাবেস নেই: সেটিংস পড়তে গেলেই এরর
        $real = DB::getDefaultConnection();
        cache()->flush();
        config(['database.connections.dead' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x', 'password' => '']]);
        DB::setDefaultConnection('dead');
        $watch = $this->app->make(DatabaseWatch::class);
        $watch->inspect(new PDOException('SQLSTATE[42S02]: Base table or view not found: 1146'));
        $watch->inspect($down);
        $this->assertSame([], $this->sent());
        $this->travel(1)->minutes();
        $watch->inspect($down);
        $this->travel(1)->minutes();
        $watch->inspect($down);
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('MySQL', $this->sent()[0]);

        DB::setDefaultConnection($real);
        $this->runChecks(2);
        $alert = Alert::sole();
        $this->assertSame(['server:database', 'resolved'], [$alert->key, $alert->status]);
        $this->assertCount(2, $this->sent());
        $this->assertStringContainsString('✅ ঠিক হয়েছে', $this->sent()[1]);
    }

    public function test_brief_database_restart_is_ignored(): void
    {
        $watch = $this->app->make(DatabaseWatch::class);
        $watch->inspect(new PDOException('SQLSTATE[HY000] [2002] refused'));
        $this->runChecks();
        $this->assertSame(0, Alert::count());
    }

    public function test_critical_alert_escalates_to_sms_once(): void
    {
        Setting::put(AlertEscalation::GROUP, 'escalate_minutes', 15);
        Setting::put(AlertEscalation::GROUP, 'escalate_mobiles', '01711111111, 01822222222, ভুল');
        $center = $this->app->make(AlertCenter::class);
        $center->raise('server:cpu', 'cpu', Alert::CRITICAL, 'সিপিইউ ৯৫%');
        $center->flush();
        $escalation = $this->app->make(AlertEscalation::class);

        // সময় হয়নি
        $this->assertSame(0, $escalation->run());
        $this->assertSame(0, NotificationLog::where('channel', 'sms')->count());

        $this->travel(16)->minutes();
        $this->assertSame(1, $escalation->run());
        $logs = NotificationLog::where('channel', 'sms')->get();
        $this->assertSame(['8801711111111', '8801822222222'], $logs->pluck('to')->all());
        $this->assertStringContainsString('সিপিইউ ৯৫%', (string) $logs[0]->body);
        $this->assertNotNull(Alert::sole()->escalated_at);

        // দ্বিতীয়বার আর যায় না
        $this->travel(30)->minutes();
        $this->assertSame(0, $escalation->run());
        $this->assertSame(2, NotificationLog::where('channel', 'sms')->count());
    }

    public function test_escalation_is_off_without_mobiles_or_minutes(): void
    {
        $center = $this->app->make(AlertCenter::class);
        $center->raise('server:cpu', 'cpu', Alert::CRITICAL, 'সিপিইউ ৯৫%');
        $center->flush();
        $this->travel(60)->minutes();
        $escalation = $this->app->make(AlertEscalation::class);
        $this->assertSame(0, $escalation->run());

        Setting::put(AlertEscalation::GROUP, 'escalate_mobiles', '01711111111');
        Setting::put(AlertEscalation::GROUP, 'escalate_minutes', 0);
        $this->assertSame(0, $escalation->run());
        $this->assertNull(Alert::sole()->escalated_at);
    }

    // ── API ────────────────────────────────────────────────

    public function test_permissions(): void
    {
        $this->getJson(self::API.'/health')->assertUnauthorized();
        $this->actingAsRole('support');
        foreach (['/health', '/alerts', '/alerts/active', '/telegram'] as $path) {
            $this->getJson(self::API.$path)->assertForbidden();
        }
        $this->actingAsRole('admin');
        foreach (['/health', '/alerts', '/alerts/active', '/telegram'] as $path) {
            $this->getJson(self::API.$path)->assertOk();
        }
    }

    public function test_health_and_alert_api(): void
    {
        $user = $this->actingAsRole('admin');
        $this->probe->disk = 95;
        $this->runChecks();

        $this->getJson(self::API.'/health')->assertJsonPath('data.is_current', true)->assertJsonPath('data.history.0.1', 20)
            ->assertJsonFragment(['type' => 'disk', 'target' => 'F:', 'level' => 'critical']);
        $this->getJson(self::API.'/alerts?filter[status]=open')->assertJsonPath('meta.total', 1);
        $id = $this->getJson(self::API.'/alerts/active')->assertJsonPath('data.open_count', 1)->json('data.items.0.id');

        $this->postJson(self::API."/alerts/{$id}/acknowledge")->assertOk();
        $this->postJson(self::API."/alerts/{$id}/acknowledge")->assertConflict();
        $this->getJson(self::API.'/alerts/active')->assertJsonPath('data.open_count', 0)->assertJsonPath('data.items.0.acknowledged_by', $user->name);
        $this->assertSame(1, AuditLog::where('action', 'alert_acknowledged')->count());

        $this->travel(1)->hours();
        $this->getJson(self::API.'/health')->assertJsonPath('data.is_current', false);
    }

    public function test_telegram_settings_and_test_message(): void
    {
        $this->actingAsRole('super_admin');
        $token = '123456:ABCdefGHIjklMNOpqrsTUVwxyz';
        $this->putJson(self::API.'/telegram', ['chat_id' => '42'])->assertJsonValidationErrors('bot_token');
        $this->putJson(self::API.'/telegram', ['chat_id' => '-10042', 'bot_token' => $token])->assertOk();
        $this->putJson(self::API.'/telegram', ['chat_id' => '-10043'])->assertOk(); // token আগেরটাই থাকে

        $this->assertStringNotContainsString($token, $this->getJson(self::API.'/telegram')->assertJsonPath('data.chat_id', '-10043')->content());
        $this->assertStringNotContainsString($token, AuditLog::all()->toJson().DB::table('settings')->pluck('value')->join('|'));

        Http::fake(['api.telegram.org/*' => Http::sequence()->push(['ok' => true])->push(['ok' => false, 'description' => 'chat not found'], 400)]);
        $this->postJson(self::API.'/telegram/test')->assertOk();
        $this->postJson(self::API.'/telegram/test')->assertUnprocessable();
    }
}

class FakeProbe extends Probe
{
    public int $cpu = 20;

    public int $disk = 40;

    public bool $internet = true;

    public ?float $offset = 0.1;

    public ?string $webError = null;

    public bool $broken = false;

    public function system(): array
    {
        return $this->broken ? throw new RuntimeException('no data') : ['cpu' => $this->cpu, 'memory_total' => 1000, 'memory_used' => 500, 'boot' => 0];
    }

    public function disks(): array
    {
        return $this->broken ? throw new RuntimeException('no data') : ['F:' => ['used' => $this->disk, 'total' => 100]];
    }

    public function connections(): array
    {
        return ['used' => 3, 'max' => 151];
    }

    public function clockOffset(): ?float
    {
        return $this->offset;
    }

    public function internet(): bool
    {
        return $this->internet;
    }

    public function web(): int
    {
        return $this->webError ? throw new RuntimeException($this->webError) : 100;
    }
}
