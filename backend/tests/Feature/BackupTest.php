<?php

namespace Tests\Feature;

use App\Modules\Backup\Jobs\RunBackup;
use App\Modules\Backup\Models\Backup;
use App\Modules\Backup\Services\BackupService;
use App\Modules\Backup\Services\RestoreService;
use App\Modules\Backup\Support\BackupKey;
use App\Modules\Backup\Support\Cipher;
use App\Modules\Backup\Support\Database;
use App\Modules\Backup\Support\Drive;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/** ফেজ ১ ধাপ ৩: ব্যাকআপ। আসল mysqldump/rclone চালানো হয় না, নকল দিয়ে পুরো চক্র যাচাই। */
class BackupTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio/backups';

    private string $dir;

    private FakeDatabase $database;

    private FakeDrive $drive;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Http::preventStrayRequests();

        $this->dir = sys_get_temp_dir().'/smartisp-backup-test-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->dir.'/uploads');
        config(['backup.path' => $this->dir.'/backups', 'backup.directories' => [$this->dir.'/uploads']]);

        $this->app->instance(Database::class, $this->database = new FakeDatabase);
        $this->app->instance(Drive::class, $this->drive = new FakeDrive);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function service(): BackupService
    {
        return $this->app->make(BackupService::class);
    }

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create(['password' => 'secret123'])->assignRole($role);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function backup(int $daysAgo, array $attributes = []): Backup
    {
        $name = "old/{$daysAgo}-".bin2hex(random_bytes(3)).'.enc';
        File::ensureDirectoryExists($this->dir.'/backups/old');
        File::put($this->dir.'/backups/'.$name, 'x');

        return Backup::create($attributes + [
            'type' => Backup::DATABASE, 'is_full' => true, 'trigger' => 'scheduled', 'file_name' => basename($name), 'local_path' => $name,
            'status' => 'success', 'started_at' => now()->subDays($daysAgo), 'finished_at' => now()->subDays($daysAgo),
        ]);
    }

    private function telegram(): void
    {
        Setting::put('notification', 'telegram_bot_token', '123:abcdefghijklmnopqrstuvwx', encrypted: true);
        Setting::put('notification', 'telegram_chat_id', '42');
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    }

    // ── encryption ─────────────────────────────────────────

    public function test_cipher_round_trips_every_block_boundary(): void
    {
        $file = $this->dir.'/c.enc';
        foreach ([0, 1, 15, 16, 17, 1048575, 1048576, 1048577, 2500000] as $size) {
            $plain = $size ? random_bytes($size) : '';
            $writer = Cipher::writer($file, 'key');
            foreach (str_split($plain, 70001) as $part) {
                $writer->write($part);
            }
            $writer->finish();

            $out = '';
            Cipher::decrypt($file, 'key', function ($data) use (&$out) {
                $out .= $data;
            });
            $this->assertTrue($plain === $out, "size {$size}");
        }
    }

    public function test_wrong_key_never_yields_a_restore(): void
    {
        $key = BackupKey::create();
        $this->service()->run('manual');
        $file = Backup::where('type', 'database')->first()->localFile();

        $this->expectException(RuntimeException::class);
        $this->app->make(RestoreService::class)->importDatabase($file, $key.'x', 'other');
    }

    // ── ব্যাকআপ চক্র ───────────────────────────────────────

    public function test_refuses_to_run_without_a_key(): void
    {
        $this->expectException(RuntimeException::class);
        $this->service()->run('manual');
    }

    public function test_run_creates_encrypted_database_and_file_backups(): void
    {
        $key = BackupKey::create();
        File::put($this->dir.'/uploads/logo.png', 'logo');

        $this->assertTrue($this->service()->run('scheduled'));

        $backup = Backup::where('type', 'database')->sole();
        $this->assertSame('success', $backup->status);
        $this->assertSame(hash_file('sha256', $backup->localFile()), $backup->sha256);
        $this->assertSame(BackupKey::fingerprint($key), $backup->key_fingerprint);
        $this->assertStringNotContainsString('CREATE TABLE', file_get_contents($backup->localFile()));
        $this->assertNull($backup->drive_path); // Drive যুক্ত নয়
        $this->assertTrue(Backup::where('type', 'files')->sole()->is_full);
        $this->assertSame([], glob($this->dir.'/backups/*/*/*.zip')); // এনক্রিপ্ট না করা কিছু পড়ে নেই

        $this->app->make(RestoreService::class)->importDatabase($backup->localFile(), $key, 'other');
        $this->assertSame($this->database->sql, $this->database->imported);
    }

    public function test_files_backup_is_incremental_and_skipped_when_unchanged(): void
    {
        BackupKey::create();
        config(['backup.directories' => [$this->dir.'/uploads']]);
        $this->travelTo(now()->addHours(3)); // .env ও ফাইল আগের
        $this->service()->run('scheduled');
        $this->travel(3)->hours();
        $this->service()->run('scheduled');
        $this->assertSame(1, Backup::where('type', 'files')->count());

        File::put($this->dir.'/uploads/new.png', 'n');
        touch($this->dir.'/uploads/new.png', now()->timestamp);
        $this->travel(3)->hours();
        $this->service()->run('scheduled');
        $this->assertFalse(Backup::where('type', 'files')->latest('id')->first()->is_full);

        $this->travel(8)->days();
        $this->service()->run('scheduled');
        $this->assertTrue(Backup::where('type', 'files')->latest('id')->first()->is_full);
    }

    public function test_failed_dump_is_recorded_alerted_and_leaves_no_file(): void
    {
        BackupKey::create();
        $this->telegram();
        $this->database->fail = true;

        $this->assertFalse($this->service()->run('scheduled'));

        $backup = Backup::where('type', 'database')->sole();
        $this->assertSame('failed', $backup->status);
        $this->assertStringContainsString('dump broke', $backup->error);
        $this->assertSame([], glob($this->dir.'/backups/*/*/*db*'));
        Http::assertSent(fn ($request) => $request['chat_id'] === '42' && str_contains($request['text'], 'dump broke'));
    }

    public function test_interrupted_backup_is_marked_failed_next_time(): void
    {
        BackupKey::create();
        $stuck = $this->backup(0, ['status' => 'running', 'local_path' => null]);
        $this->service()->run('manual');
        $this->assertSame('failed', $stuck->fresh()->status);
    }

    public function test_due_once_per_three_hour_slot(): void
    {
        $this->travelTo(today()->setTime(10, 20));
        $this->assertFalse($this->service()->isDue()); // key নেই
        BackupKey::create();
        $this->assertTrue($this->service()->isDue());

        $this->artisan('backup:run --due')->assertSuccessful();
        $this->assertFalse($this->service()->isDue());
        $this->assertSame('12:00', $this->service()->nextAt()->format('H:i'));

        $this->travelTo(today()->setTime(12, 0, 5));
        $this->assertTrue($this->service()->isDue());
    }

    // ── Drive ও মেয়াদ ─────────────────────────────────────

    public function test_failed_upload_keeps_local_copy_and_retries(): void
    {
        BackupKey::create();
        $this->drive->connected = $this->drive->fail = true;
        $this->assertFalse($this->service()->run('scheduled'));
        $backup = Backup::where('type', 'database')->sole();
        $this->assertSame('success', $backup->status);
        $this->assertNull($backup->drive_path);

        $this->drive->fail = false;
        $this->travel(3)->hours();
        $this->assertTrue($this->service()->run('scheduled'));
        $this->assertTrue($backup->fresh()->onDrive());
        $this->assertNull($backup->fresh()->upload_error);
        $this->assertSame(0, Backup::successful()->whereNull('drive_path')->count());
    }

    public function test_retention_local_7_days_drive_30_days(): void
    {
        config(['backup.min_keep' => 1]);
        $this->drive->connected = true;
        $recent = $this->backup(3, ['drive_path' => 'a']);
        $week = $this->backup(10, ['drive_path' => 'b']);
        $month = $this->backup(31, ['drive_path' => 'c']);
        $localOnly = $this->backup(10);
        $localOld = $this->backup(31);
        $this->backup(0, ['drive_path' => 'd']);

        $this->service()->cleanup();

        $this->assertNotNull($recent->fresh()->localFile());
        $this->assertNull($week->fresh()->localFile());
        $this->assertTrue($week->fresh()->onDrive());
        $this->assertSame('deleted', $month->fresh()->status);
        $this->assertSame(['c'], $this->drive->deleted);
        $this->assertNotNull($localOnly->fresh()->localFile()); // Drive এ যায়নি, তাই ৩০ দিন থাকবে
        $this->assertSame('deleted', $localOld->fresh()->status);
    }

    public function test_retention_never_deletes_when_latest_failed_or_below_minimum(): void
    {
        config(['backup.min_keep' => 2]);
        $old = $this->backup(40);
        $older = $this->backup(41);
        $this->service()->cleanup();
        $this->assertNotNull($old->fresh()->localFile()); // শেষ ২টা সবসময় থাকে
        $this->assertNotNull($older->fresh()->localFile());

        config(['backup.min_keep' => 1]);
        $this->backup(0, ['status' => 'failed']);
        $this->service()->cleanup();
        $this->assertNotNull($old->fresh()->localFile());
        $this->assertNotNull($older->fresh()->localFile());
    }

    public function test_full_file_backup_stays_while_incrementals_need_it(): void
    {
        $files = ['type' => Backup::FILES];
        $ancient = $this->backup(45, $files);
        $base = $this->backup(35, $files);
        $partial = $this->backup(33, $files + ['is_full' => false]);
        $this->backup(28, $files);
        $this->backup(0);

        $this->service()->cleanup();

        $this->assertSame('deleted', $ancient->fresh()->status);
        $this->assertSame('success', $base->fresh()->status);
        $this->assertSame('success', $partial->fresh()->status);
    }

    // ── রিস্টোর ────────────────────────────────────────────

    public function test_weekly_restore_test_uses_and_drops_a_temporary_database(): void
    {
        BackupKey::create();
        $this->service()->run('manual');
        $test = $this->app->make(RestoreService::class)->test();

        $this->assertSame('success', $test->status, (string) $test->error);
        $this->assertSame(3, $test->tables_count);
        $this->assertSame(['live_restore_test', 'live_restore_test'], $this->database->dropped);

        File::append(Backup::where('type', 'database')->sole()->localFile(), 'corrupt');
        $test = $this->app->make(RestoreService::class)->test();
        $this->assertSame('failed', $test->status);
        $this->assertStringContainsString('checksum', $test->error);
    }

    public function test_restore_into_a_filled_database_needs_its_name_typed(): void
    {
        BackupKey::create();
        $this->service()->run('manual');
        $id = Backup::where('type', 'database')->sole()->id;

        $this->artisan("backup:restore {$id} --database=live")
            ->expectsQuestion('চালিয়ে যেতে ডাটাবেসের নাম (live) লিখুন', 'yes')->assertFailed();
        $this->assertSame('', $this->database->imported);

        $this->artisan("backup:restore {$id} --database=live")
            ->expectsQuestion('চালিয়ে যেতে ডাটাবেসের নাম (live) লিখুন', 'live')->assertSuccessful();
        $this->assertSame($this->database->sql, $this->database->imported);
        $this->assertSame(2, Backup::where('type', 'database')->count()); // আগে নিরাপত্তা কপি

        $this->database->fail = true; // নিরাপত্তা কপি না হলে রিস্টোরও না
        $this->database->imported = '';
        try {
            $this->artisan("backup:restore {$id} --database=live")
                ->expectsQuestion('চালিয়ে যেতে ডাটাবেসের নাম (live) লিখুন', 'live')->run();
            $this->fail('রিস্টোর থামা উচিত ছিল');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('রিস্টোর বন্ধ', $e->getMessage());
        }
        $this->assertSame('', $this->database->imported);
    }

    // ── API ────────────────────────────────────────────────

    public function test_permissions(): void
    {
        $this->getJson(self::API)->assertUnauthorized();

        $this->actingAsRole('support');
        $this->getJson(self::API)->assertForbidden();
        $this->getJson(self::API.'/status')->assertForbidden();
        $this->postJson(self::API)->assertForbidden();

        $this->actingAsRole('admin'); // ব্যাকআপ চালাতে পারে, key দেখতে পারে না
        $this->getJson(self::API)->assertOk();
        $this->postJson(self::API.'/key', ['password' => 'secret123'])->assertForbidden();
        $this->postJson(self::API.'/key/reveal', ['password' => 'secret123'])->assertForbidden();
    }

    public function test_key_is_created_once_and_revealed_with_password_only(): void
    {
        $this->actingAsRole('super_admin');
        $this->postJson(self::API.'/key', ['password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $key = $this->postJson(self::API.'/key', ['password' => 'secret123'])->assertOk()->json('data.key');
        $this->assertMatchesRegularExpression('/^([A-HJ-NP-Z2-9]{8}-){4}[A-HJ-NP-Z2-9]{8}$/', $key);
        $this->postJson(self::API.'/key', ['password' => 'secret123'])->assertConflict();
        $this->postJson(self::API.'/key/reveal', ['password' => 'secret123'])->assertOk()->assertJsonPath('data.key', $key);

        $this->assertStringNotContainsString($key, (string) DB::table('settings')->pluck('value')->join('|'));
        $this->assertStringNotContainsString($key, AuditLog::all()->toJson());
        $this->assertStringNotContainsString($key, $this->getJson(self::API.'/status')->assertJsonPath('data.key_created', true)->content());
        $this->assertSame(1, AuditLog::where('action', 'backup_key_viewed')->count());
    }

    public function test_run_now_is_queued_and_listed(): void
    {
        $user = $this->actingAsRole('super_admin');
        $this->postJson(self::API)->assertConflict();
        BackupKey::create();
        Queue::fake();
        $this->postJson(self::API)->assertStatus(202);
        Queue::assertPushedOn('backup', RunBackup::class);

        $this->service()->run('manual', $user->id);
        $backup = Backup::where('type', 'database')->sole();
        $this->getJson(self::API.'?filter[type]=database')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.created_by', $user->name)->assertJsonPath('data.0.has_local', true);
        $this->getJson(self::API.'/status')->assertJsonPath('data.is_stale', false)->assertJsonPath('data.drive_connected', false);

        $this->get(self::API."/{$backup->id}/download")->assertOk()->assertDownload();
        $this->assertSame(1, AuditLog::where('action', 'backup_downloaded')->count());
        File::delete($backup->localFile());
        $this->getJson(self::API."/{$backup->id}/download")->assertNotFound();

        $this->travel(5)->hours();
        $this->getJson(self::API.'/status')->assertJsonPath('data.is_stale', true);
    }

    public function test_telegram_settings_and_test_message(): void
    {
        $this->actingAsRole('super_admin');
        $token = '123456:ABCdefGHIjklMNOpqrsTUVwxyz';
        $this->putJson(self::API.'/telegram', ['chat_id' => '42'])->assertJsonValidationErrors('bot_token');
        $this->putJson(self::API.'/telegram', ['chat_id' => '-10042', 'bot_token' => $token])->assertOk();
        $this->putJson(self::API.'/telegram', ['chat_id' => '-10043'])->assertOk(); // token আগেরটাই থাকে

        $this->assertStringNotContainsString($token, $this->getJson(self::API.'/status')->assertJsonPath('data.telegram_chat_id', '-10043')->content());
        $this->assertStringNotContainsString($token, AuditLog::all()->toJson().DB::table('settings')->pluck('value')->join('|'));

        Http::fake(['api.telegram.org/*' => Http::sequence()->push(['ok' => true])->push(['ok' => false, 'description' => 'chat not found'], 400)]);
        $this->postJson(self::API.'/telegram/test')->assertOk();
        $this->postJson(self::API.'/telegram/test')->assertUnprocessable();
    }
}

class FakeDatabase extends Database
{
    public string $sql = "CREATE TABLE users (id int);\n-- Dump completed\n";

    public string $imported = '';

    public bool $fail = false;

    /** @var list<string> */
    public array $dropped = [];

    public function dump(callable $sink): void
    {
        $sink(substr($this->sql, 0, 10));
        if ($this->fail) {
            throw new RuntimeException('dump broke');
        }
        $sink(substr($this->sql, 10));
    }

    public function import(string $database, callable $source): void
    {
        $this->imported = '';
        $source(function (string $data) {
            $this->imported .= $data;
        });
    }

    public function query(string $sql, ?string $database = null): array
    {
        return [['5'], ['7']];
    }

    public function create(string $database): void {}

    public function drop(string $database): void
    {
        $this->dropped[] = $database;
    }

    public function tables(string $database): array
    {
        return ['users', 'settings', 'migrations'];
    }

    public function live(): string
    {
        return 'live';
    }
}

class FakeDrive extends Drive
{
    public bool $connected = false;

    public bool $fail = false;

    /** @var list<string> */
    public array $deleted = [];

    public function connected(): bool
    {
        return $this->connected;
    }

    public function upload(string $file, string $path): string
    {
        return $this->fail ? throw new RuntimeException('no internet') : $path;
    }

    public function delete(string $path): void
    {
        $this->deleted[] = $path;
    }

    public function usage(): array
    {
        return ['total' => 100, 'used' => 10, 'free' => 90];
    }
}
