<?php

namespace Tests\Feature;

use App\Modules\Accounts\Services\Journal;
use App\Modules\Btrc\Services\ArchiveService;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Services\CustomerRegistrar;
use App\Modules\Demo\Services\DemoCleaner;
use App\Modules\Demo\Support\Demo;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterPoller;
use App\Modules\Network\Services\RouterSync;
use App\Modules\Notification\Services\SmsService;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Services\DevicePoller;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** demo:seed ও demo:clear: সব মডিউলে তথ্য, হিসাব মেলে, কিছু বাইরে যায় না, মুছলে আগের অবস্থা */
class DemoTest extends TestCase
{
    use RefreshDatabase;

    /** ডেমোতে যেগুলো ফাঁকা থাকার কথা: সিস্টেমের নিজের, অথবা আসল ঘটনা ছাড়া হয় না */
    private const EMPTY = ['cache', 'cache_locks', 'job_batches', 'jobs', 'failed_jobs', 'sessions', 'password_reset_tokens', 'personal_access_tokens', 'model_has_permissions', 'server_metrics', 'backups', 'backup_restore_tests',
        'otp_codes', 'nas', 'radacct', 'radcheck', 'radgroupcheck', 'radgroupreply', 'radpostauth', 'radreply', 'radusergroup', 'ticket_attachments', 'trash_items', 'customer_app_devices'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        Http::preventStrayRequests();
        Setting::put('btrc', 'archive_path', $this->archive = str_replace('\\', '/', sys_get_temp_dir()).'/demo-'.uniqid());
    }

    private string $archive;

    protected function tearDown(): void
    {
        foreach (glob($this->archive.'/*/*') ?: [] as $file) {
            @chmod($file, 0640);
            @unlink($file);
        }
        array_map('rmdir', glob($this->archive.'/*') ?: []);
        is_dir($this->archive) && rmdir($this->archive);
        parent::tearDown();
    }

    private function counts(): array
    {
        $counts = [];
        foreach (Schema::getTableListing(null, false) as $table) {
            str_starts_with($table, 'sqlite_') || $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }

    public function test_demo_fills_every_module_and_clears_back(): void
    {
        $owner = User::create(['name' => 'মালিক', 'email' => 'owner@test.local', 'password' => 'secret-123', 'status' => 'active']);
        $owner->assignRole('super_admin');
        $before = $this->counts();
        $settings = DB::table('settings')->orderBy('id')->get(['group', 'key', 'value'])->all();

        $this->artisan('demo:seed', ['--months' => 3, '--password' => 'demo-pass-1'])->assertSuccessful();
        $empty = array_keys(array_filter($this->counts(), fn ($n) => $n === 0));
        $this->assertSame([], array_values(array_diff($empty, self::EMPTY)), 'এই টেবিলগুলোতে ডেমো নেই');

        // হিসাব মেলে
        $this->assertEqualsWithDelta(0, DB::table('journal_lines')->sum(DB::raw('debit - credit')), 0.01);
        $receivable = app(Journal::class)->balance(app(Journal::class)->id('receivable'));
        $this->assertEqualsWithDelta(Customer::withoutGlobalScopes()->sum('balance'), $receivable, 0.01);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('notification_logs')->where('status', 'queued')->count());
        $this->assertTrue(app(ArchiveService::class)->verify()['ok'] ?? true);
        $this->assertGreaterThan(20, Customer::withoutGlobalScopes()->where('status', 'active')->count());
        $this->assertGreaterThan(0, Customer::withoutGlobalScopes()->where('status', 'suspended')->count());

        // ডেমো ডিভাইস ও নম্বরে কিছু যায় না
        $router = Router::withoutGlobalScopes()->first();
        $this->assertTrue(app(RouterPoller::class)->poll($router));
        CustomerService::withoutGlobalScopes()->where('router_id', $router->id)->first()->update(['sync_status' => 'pending']);
        app(RouterSync::class)->run($router);
        $this->assertSame(0, CustomerService::withoutGlobalScopes()->where('sync_status', 'pending')->count());
        $this->assertTrue(app(DevicePoller::class)->poll(NetworkDevice::where('type', 'olt')->first()));
        $this->assertSame('test', app(SmsService::class)->send(Demo::MOBILE.'005', 'x', [], true)->status);
        $this->artisan('demo:seed')->assertFailed(); // দুবার নয়

        // ডেমোর পরে: ডেমো কাস্টমারে নতুন কাজ, আর মালিকের নিজের একজন কাস্টমার ডেমো প্যাকেজে
        $this->artisan('billing:run');
        $package = Package::where('connection_type', 'pppoe')->first();
        $branch = Branch::create(['code' => 'REAL', 'name' => 'আসল ব্রাঞ্চ', 'status' => 'active']);
        $real = app(CustomerRegistrar::class)->create(['branch_id' => $branch->id, 'name' => 'আসল কাস্টমার', 'mobile' => '01711000000', 'status' => 'active']);
        CustomerService::create(['customer_id' => $real->id, 'package_id' => $package->id, 'connection_type' => 'pppoe', 'username' => 'real1', 'status' => 'active']);

        $this->artisan('demo:clear', ['--force' => true])->assertSuccessful();
        $this->assertSame([$real->id], Customer::withoutGlobalScopes()->withTrashed()->pluck('id')->all());
        $this->assertSame([$package->id], Package::withTrashed()->pluck('id')->all()); // আসল কাস্টমার ব্যবহার করছে
        $this->assertSame(['owner@test.local'], User::withTrashed()->pluck('email')->all());
        $changed = array_filter(array_map(fn ($now, $was) => $now - $was, $after = $this->counts(), $before));
        $names = array_keys($after);
        $left = [];
        foreach ($changed as $i => $n) {
            $left[$names[$i]] = $n;
        }
        ksort($left);
        unset($left['audit_logs'], $left['alerts'], $left['settings']); // মালিকের নিজের কাজের লগ; সেটিংস নিচে মেলানো
        $this->assertSame(['branches' => 1, 'customer_services' => 1, 'customers' => 1, 'packages' => 1], $left);
        $this->assertEquals($settings, DB::table('settings')->where('group', '!=', 'accounts_sync')->orderBy('id')->get(['group', 'key', 'value'])->all());
        $this->assertSame([], Storage::disk('local')->allFiles('cms'));
        $this->assertSame([], Storage::disk('local')->allFiles('kyc'));
        $this->assertSame([], glob($this->archive.'/*/*'));
        $this->assertNull(Demo::manifest());
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        $this->assertIsArray(DemoCleaner::marks());
    }

    public function test_demo_is_refused_where_real_customers_exist(): void
    {
        $branch = Branch::create(['code' => 'REAL', 'name' => 'আসল', 'status' => 'active']);
        app(CustomerRegistrar::class)->create(['branch_id' => $branch->id, 'name' => 'আসল', 'mobile' => '01711000000', 'status' => 'active']);
        $this->artisan('demo:seed')->assertFailed();
        $this->assertNull(Demo::manifest());
        $this->artisan('demo:clear')->assertSuccessful();
        $this->assertSame(1, Customer::withoutGlobalScopes()->count());
    }
}
