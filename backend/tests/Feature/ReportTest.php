<?php

namespace Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Package\Models\Package;
use App\Modules\Report\Models\ReportTemplate;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private Branch $branch;

    private Zone $zone1;

    private Zone $zone2;

    private Area $area1;

    private Area $area2;

    private Package $home;

    private Package $pro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $this->zone1 = Zone::create(['branch_id' => $this->branch->id, 'name' => 'উত্তরা']);
        $this->zone2 = Zone::create(['branch_id' => $this->branch->id, 'name' => 'মিরপুর']);
        $this->area1 = Area::create(['zone_id' => $this->zone1->id, 'name' => 'সেক্টর ১০']);
        $this->area2 = Area::create(['zone_id' => $this->zone2->id, 'name' => 'সেকশন ২']);
        $package = ['connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active'];
        $this->home = Package::create(['name' => 'Home 20', 'price' => 1000] + $package);
        $this->pro = Package::create(['name' => 'Pro 40', 'price' => 1500, 'download_kbps' => 40000] + $package);
        $this->actingAsRole('admin');
    }

    private function actingAsRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function customer(string $name, string $mobile, Area $area, ?Package $package = null): Customer
    {
        $id = $this->postJson(self::API.'/customers', ['name' => $name, 'mobile' => $mobile, 'address' => 'ঢাকা', 'branch_id' => $this->branch->id,
            'zone_id' => $area->zone_id, 'area_id' => $area->id])->assertCreated()->json('data.id');
        if ($package) {
            $this->postJson(self::API."/customers/{$id}/services", ['package_id' => $package->id, 'username' => 'u'.$mobile, 'password' => 'pppsecret',
                'start_date' => today()->toDateString(), 'first_bill' => 'full'])->assertCreated();
        }

        return Customer::findOrFail($id);
    }

    private function pay(Customer $customer, float $amount, string $method = 'cash'): void
    {
        $this->postJson(self::API."/customers/{$customer->id}/payments", ['amount' => $amount, 'method' => $method] + ($method === 'cash' ? [] : ['reference' => 'TRX'.$customer->id]))
            ->assertCreated();
    }

    /** @return array<string, mixed> */
    private function report(string $key, array $params = []): array
    {
        return $this->getJson(self::API."/reports/{$key}?".http_build_query($params))->assertOk()->json('data');
    }

    private function seedData(): array
    {
        $karim = $this->customer('Karim', '01711111111', $this->area1, $this->home);
        $rahim = $this->customer('Rahim', '01722222222', $this->area2, $this->pro);
        $new = $this->customer('Notun', '01733333333', $this->area1);
        $this->pay($karim, 300);
        $this->pay($rahim, 1500, 'bkash');
        // করিমের বিল অনেক পুরোনো ধরা হলো → ৯০+ দিনের বকেয়া
        Invoice::where('customer_id', $karim->id)->update(['due_date' => '2026-08-01']);

        return [$karim, $rahim, $new];
    }

    public function test_dues_aging_collection_and_breakdowns(): void
    {
        [$karim, , $new] = $this->seedData();

        $dues = $this->report('dues');
        $this->assertCount(1, $dues['rows']);
        $this->assertEquals(['name' => 'Karim', 'total' => 700, 'd90p' => 700, 'd30' => 0], array_intersect_key($dues['rows'][0], array_flip(['name', 'total', 'd90p', 'd30'])));
        $this->assertSame('2026-08-01', $dues['rows'][0]['oldest']);
        $this->assertEquals(700, $dues['totals']['total']);
        $this->assertSame([1, 700, 700], array_column($dues['summary'], 'value'));

        $byDay = $this->report('collection');
        $this->assertSame([['day' => '2026-12-10', 'count' => 2, 'amount' => 1800]], array_map(fn ($r) => array_map(fn ($v) => is_float($v) ? (int) $v : $v, $r), $byDay['rows']));
        $this->assertSame(['from' => '2026-12-01', 'to' => '2026-12-10'], $byDay['period']);
        $this->assertEquals(['bkash' => 1500, 'cash' => 300], collect($this->report('collection', ['group_by' => 'method'])['rows'])->pluck('amount', 'method')->all());
        $this->assertCount(1, $this->report('collection', ['group_by' => 'collector'])['rows']);
        $detail = $this->report('collection', ['group_by' => 'detail', 'method' => 'cash']);
        $this->assertCount(1, $detail['rows']);
        $this->assertSame('Karim', $detail['rows'][0]['name']);
        $this->assertEquals(1800, $this->report('collection', ['group_by' => 'month'])['totals']['amount']);
        $this->assertCount(0, $this->report('collection', ['from' => '2026-11-01', 'to' => '2026-11-30'])['rows']);

        $areas = collect($this->report('areas')['rows'])->keyBy('area');
        $this->assertEquals([2, 1000, 300, 700], [$areas['সেক্টর ১০']['customers'], $areas['সেক্টর ১০']['billed'], $areas['সেক্টর ১০']['collected'], $areas['সেক্টর ১০']['due']]);
        $this->assertEquals([1, 1500, 1500, 0], [$areas['সেকশন ২']['customers'], $areas['সেকশন ২']['billed'], $areas['সেকশন ২']['collected'], $areas['সেকশন ২']['due']]);
        $this->assertCount(1, $this->report('areas', ['zone_id' => $this->zone2->id])['rows']);

        $packages = collect($this->report('packages')['rows'])->keyBy('package');
        $this->assertEquals([1, 1, 1000, 1000], [$packages['Home 20']['active'], $packages['Home 20']['new'], $packages['Home 20']['monthly'], $packages['Home 20']['billed']]);
        $this->assertEquals(1500, $packages['Pro 40']['billed']);

        $customers = $this->report('customers');
        $this->assertCount(3, $customers['rows']);
        $this->assertSame([3, 0, 3], array_column($customers['summary'], 'value'));
        $this->putJson(self::API."/customers/{$new->id}/status", ['status' => 'left'])->assertOk();
        $left = $this->report('customers', ['type' => 'left']);
        $this->assertSame(['Notun'], array_column($left['rows'], 'name'));
        $this->assertSame([3, 1, 2], array_column($left['summary'], 'value'));

        // করিমের মেয়াদ (আংশিক পেমেন্টে) ৭ দিনের মধ্যে, রহিমের পরের মাসে
        $this->assertSame(['Karim'], array_column($this->report('expiry')['rows'], 'name'));
        $this->assertSame(['Karim', 'Rahim'], array_column($this->report('expiry', ['to' => '2027-01-31'])['rows'], 'name'));

        $btrc = $this->report('btrc');
        $this->assertSame([2, 2], array_column($btrc['summary'], 'value'));
        $this->assertSame([20, 40], array_map('intval', array_column($btrc['rows'], 'download')));
        $this->assertSame([], $this->report('resellers')['rows']);
        $this->assertSame($karim->id, $dues['rows'][0]['customer_id']);
    }

    public function test_excel_export_permissions_and_limits(): void
    {
        $this->seedData();

        $res = $this->get(self::API.'/reports/dues/export', ['Accept' => 'application/json'])->assertOk();
        $this->assertStringContainsString('spreadsheetml', $res->headers->get('content-type'));
        $this->assertStringContainsString('report-dues-2026-12-10.xlsx', $res->headers->get('content-disposition'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'report_exported']);
        foreach (['collection', 'areas', 'packages', 'resellers', 'customers', 'expiry', 'btrc'] as $key) {
            $this->get(self::API."/reports/{$key}/export?group_by=detail", ['Accept' => 'application/json'])->assertOk();
        }

        $this->getJson(self::API.'/reports/collection?from=2026-12-10&to=2026-12-01')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getJson(self::API.'/reports/collection?from=2025-01-01&to=2026-12-01')->assertUnprocessable();
        $this->getJson(self::API.'/reports/nai')->assertNotFound();

        $this->actingAsRole('support'); // রিপোর্টের অনুমতি নেই
        $this->getJson(self::API.'/reports/dues')->assertForbidden();
        $this->actingAsRole('accountant');
        $this->getJson(self::API.'/reports/dues')->assertOk();
    }

    public function test_saved_report_templates_keep_filters_and_columns(): void
    {
        $this->seedData();
        $url = self::API.'/reports/templates';

        // কলাম বাছলে শুধু সেগুলোই আসে, কিন্তু সব কলামের তালিকাও সাথে থাকে
        $res = $this->getJson(self::API.'/reports/dues?columns=name,total')->assertOk();
        $this->assertSame(['name', 'total'], array_column($res->json('data.columns'), 'key'));
        $all = $res->json('data.all_columns');
        $this->assertGreaterThan(2, count($all));
        // চেনা কলাম একটাও না থাকলে সব কলামই থাকে
        $this->getJson(self::API.'/reports/dues?columns=nai')->assertOk()->assertJsonCount(count($all), 'data.columns');

        $id = $this->postJson($url, ['name' => 'আমার বকেয়া', 'report' => 'dues', 'params' => ['zone_id' => $this->zone1->id],
            'columns' => ['name', 'total'], 'period' => 'last_month', 'is_shared' => true])->assertCreated()->json('data.id');
        $this->postJson($url, ['name' => '', 'report' => 'dues'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson($url, ['name' => 'x', 'report' => 'nai'])->assertUnprocessable()->assertJsonValidationErrors('report');
        $this->assertDatabaseHas('audit_logs', ['action' => 'report_template_saved']);

        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'আমার বকেয়া')
            ->assertJsonPath('data.0.columns', ['name', 'total'])->assertJsonPath('data.0.period', 'last_month')->assertJsonPath('data.0.mine', true);
        $this->putJson("{$url}/{$id}", ['name' => 'বকেয়া ২', 'report' => 'dues', 'columns' => ['name']])->assertOk();

        // অন্যের সেভ করা: খোলা থাকলে দেখা যায়, কিন্তু বদলানো বা মোছা যায় না
        $mine = $this->actingAsRole('accountant');
        $own = $this->postJson($url, ['name' => 'নিজের', 'report' => 'collection'])->assertCreated()->json('data.id');
        $this->getJson($url)->assertJsonCount(2, 'data');
        $this->putJson("{$url}/{$id}", ['name' => 'হ্যাক', 'report' => 'dues'])->assertForbidden();
        $this->deleteJson("{$url}/{$id}")->assertForbidden();
        $this->assertSame($mine->id, ReportTemplate::find($own)->created_by);
        $this->deleteJson("{$url}/{$own}")->assertOk();
        $this->getJson($url)->assertJsonCount(1, 'data');
    }

    public function test_reports_follow_branch_and_area_limits(): void
    {
        $this->seedData();
        $other = Branch::create(['code' => 'B2', 'name' => 'Branch 2']);
        $far = Customer::create(['code' => 'X1', 'name' => 'Dure', 'mobile' => '01744444444', 'branch_id' => $other->id, 'status' => 'pending']);

        $this->actingAsRole('admin', ['branch_id' => $other->id]);
        $this->assertSame(['Dure'], array_column($this->report('customers')['rows'], 'name'));
        $this->assertSame([], $this->report('dues')['rows']);
        $this->assertEquals(0, $this->report('collection')['totals']['amount']);

        // মিরপুর জোনে সীমিত ম্যানেজার
        $manager = $this->actingAsRole('manager', ['branch_id' => $this->branch->id]);
        $manager->scopes()->create(['scope_type' => 'zone', 'scope_id' => $this->zone2->id]);
        $manager->forgetLocationScope();
        $this->assertSame([], $this->report('dues')['rows']);
        $this->assertSame(['মিরপুর'], array_column($this->report('areas')['rows'], 'zone'));
        $this->assertEquals(1500, $this->report('collection')['totals']['amount']);
        $this->assertNotContains('Dure', array_column($this->report('customers')['rows'], 'name'));
        $this->assertNull($far->fresh()->left_at);
    }

    public function test_data_usage_report_ranks_heavy_users_and_flags_the_fup_limit(): void
    {
        $this->home->update(['data_limit_mb' => 10240]); // ১০ জিবি
        $karim = $this->customer('Karim', '01711111111', $this->area1, $this->home);
        $rahim = $this->customer('Rahim', '01722222222', $this->area2, $this->pro);
        $gb = 1073741824;
        foreach ([[$karim, 12, 3], [$rahim, 40, 5]] as [$customer, $down, $up]) {
            DB::table('service_usage_daily')->insert([
                'customer_service_id' => $customer->services()->first()->id,
                'date' => today()->toDateString(), 'bytes_down' => $down * $gb, 'bytes_up' => $up * $gb,
            ]);
        }

        $report = $this->report('usage');
        $this->assertSame(['Rahim', 'Karim'], array_column($report['rows'], 'name'));
        [$heavy, $light] = $report['rows'];
        $this->assertEquals(45, $heavy['total_gb']);
        $this->assertNull($heavy['limit_gb']); // Pro প্যাকেজে সীমা নেই
        $this->assertNull($heavy['used_pct']);
        $this->assertEquals(15, $light['total_gb']);
        $this->assertEquals(10, $light['limit_gb']);
        $this->assertEquals(150, $light['used_pct']);
        $this->assertEquals(60, $report['totals']['total_gb']);
        $this->assertEquals(1, collect($report['summary'])->firstWhere('key', 'over_limit')['value']);

        // প্যাকেজ ফিল্টার ও সময়কালের বাইরে কিছু নেই
        $this->assertSame(['Karim'], array_column($this->report('usage', ['package_id' => $this->home->id])['rows'], 'name'));
        $this->assertSame([], $this->report('usage', ['from' => '2026-11-01', 'to' => '2026-11-30'])['rows']);
    }

    public function test_churn_report_counts_each_month_and_the_rate(): void
    {
        // ২০২৬-১০ এ দুজন এলো, ২০২৬-১১ তে একজন এলো ও একজন গেল, ২০২৬-১২ তে একজন গেল
        $a = $this->customer('Ak', '01711111111', $this->area1, $this->home);
        $b = $this->customer('Dui', '01722222222', $this->area1, $this->home);
        $c = $this->customer('Tin', '01733333333', $this->area2, $this->pro);
        $a->update(['connection_date' => '2026-10-05']);
        $b->update(['connection_date' => '2026-10-20']);
        $c->update(['connection_date' => '2026-11-10']);
        $a->update(['status' => 'left', 'left_at' => '2026-11-25']);
        $b->update(['status' => 'left', 'left_at' => '2026-12-06']);

        $report = $this->report('churn', ['from' => '2026-10-01', 'to' => '2026-12-10']);
        $this->assertSame(['2026-10', '2026-11', '2026-12'], array_column($report['rows'], 'month'));
        [$oct, $nov, $dec] = $report['rows'];
        $this->assertSame([0, 2, 0, 2], [$oct['start'], $oct['new'], $oct['left'], $oct['end']]);
        $this->assertSame([2, 1, 1, 2], [$nov['start'], $nov['new'], $nov['left'], $nov['end']]);
        $this->assertEquals(50, $nov['churn_pct']);
        $this->assertEquals(0, $nov['growth_pct']);
        $this->assertSame([2, 0, 1, 1], [$dec['start'], $dec['new'], $dec['left'], $dec['end']]);
        $this->assertEquals(50, $dec['churn_pct']);
        $this->assertEquals(3, $report['totals']['new']);
        $this->assertEquals(2, $report['totals']['left']);
        $summary = collect($report['summary'])->keyBy('key');
        $this->assertEquals(1, $summary['net']['value']);
        $this->assertGreaterThan(0, $summary['avg_life']['value']);

        // শুরুতে যারা চালু ছিল তারা প্রথম মাসের "শুরুতে" গোনা হয়
        $later = $this->report('churn', ['from' => '2026-11-01', 'to' => '2026-11-30']);
        $this->assertSame(2, $later['rows'][0]['start']);
    }
}
