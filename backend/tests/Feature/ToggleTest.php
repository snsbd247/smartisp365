<?php

namespace Tests\Feature;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Cms\Models\CmsFaq;
use App\Modules\Cms\Models\CmsPage;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Field\Models\Outage;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Network\Jobs\PollRouter;
use App\Modules\Network\Models\Router;
use App\Modules\Notification\Models\SmsTemplate;
use App\Modules\Olt\Jobs\PollDevice;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** তালিকার চালু/বন্ধ বাটন */
class ToggleTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Queue::fake();
    }

    private function as(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function toggle(string $type, int $id, bool $active)
    {
        return $this->putJson(self::API."/toggle/{$type}/{$id}", ['active' => $active]);
    }

    public function test_switches_status_and_writes_audit_log(): void
    {
        $this->as('super_admin');
        $package = Package::create(['name' => 'P', 'connection_type' => 'pppoe', 'download_kbps' => 1000, 'upload_kbps' => 1000, 'price' => 500, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        $this->toggle('packages', $package->id, false)->assertOk()->assertJsonPath('data.active', false);
        $this->assertSame('inactive', $package->fresh()->status);
        $this->assertTrue(AuditLog::where('auditable_type', $package->getMorphClass())->where('auditable_id', $package->id)->where('action', 'updated')->exists());
        $this->toggle('packages', $package->id, true)->assertOk();
        $this->assertSame('active', $package->fresh()->status);

        $product = Product::create(['name' => 'ONU']);
        $this->toggle('products', $product->id, false)->assertOk();
        $this->assertFalse($product->fresh()->is_active);

        $page = CmsPage::create(['type' => 'page', 'title' => 'T', 'slug' => 't', 'status' => 'draft']);
        $this->toggle('cms-pages', $page->id, true)->assertOk();
        $this->assertSame('published', $page->fresh()->status);
        $this->assertNotNull($page->fresh()->published_at);

        $this->toggle('nothing', 1, true)->assertNotFound();
        $this->toggle('packages', 9999, true)->assertNotFound();
        $this->putJson(self::API."/toggle/packages/{$package->id}")->assertUnprocessable();
    }

    public function test_rules_of_the_edit_forms_still_hold(): void
    {
        $this->as('super_admin');
        $store = Warehouse::create(['name' => 'Main', 'type' => 'store', 'is_active' => true]);
        StockBalance::create(['warehouse_id' => $store->id, 'product_id' => Product::create(['name' => 'Cable'])->id, 'quantity' => 5]);
        $this->toggle('warehouses', $store->id, false)->assertStatus(409);
        $this->assertTrue($store->fresh()->is_active);

        $this->toggle('accounts', Account::whereNotNull('system_key')->whereDoesntHave('money')->firstOrFail()->id, false)->assertStatus(409);
        $cash = MoneyAccount::where('type', 'cash')->where('is_active', true)->get();
        $this->assertCount(1, $cash);
        $this->toggle('money', $cash[0]->id, false)->assertStatus(409);

        $otp = SmsTemplate::where('key', 'otp')->firstOrFail();
        $this->toggle('sms-templates', $otp->id, false)->assertStatus(409);
        $this->assertTrue($otp->fresh()->is_active);
    }

    public function test_permission_and_branch_are_checked(): void
    {
        $a = Branch::create(['code' => 'A', 'name' => 'A']);
        $b = Branch::create(['code' => 'B', 'name' => 'B']);
        $mine = Zone::create(['branch_id' => $a->id, 'name' => 'ZA', 'code' => 'ZA']);
        $other = Zone::create(['branch_id' => $b->id, 'name' => 'ZB', 'code' => 'ZB']);

        $this->as('admin', ['branch_id' => $a->id]);
        $this->toggle('zones', $mine->id, false)->assertOk();
        $this->toggle('zones', $other->id, false)->assertForbidden();
        $this->toggle('branches', $b->id, false)->assertForbidden();
        $this->assertSame('active', $other->fresh()->status);

        $faq = CmsFaq::create(['question' => 'Q', 'answer' => 'A']);
        $this->as('support');
        $this->toggle('cms-faqs', $faq->id, false)->assertForbidden();
        $this->toggle('zones', $mine->id, true)->assertForbidden();
        $this->assertTrue($faq->fresh()->is_active);
    }

    public function test_users_routers_and_devices(): void
    {
        $me = $this->as('super_admin');
        $seller = User::factory()->create()->assignRole('reseller');
        $reseller = Reseller::create(['user_id' => $seller->id, 'name' => 'R', 'mobile' => '01700000009', 'commission_type' => 'percent', 'commission_value' => 5, 'credit_limit' => 0, 'status' => 'active']);
        $this->putJson(self::API."/users/{$seller->id}/status", ['active' => false])->assertOk();
        $this->assertSame(['inactive', 'inactive'], [$seller->fresh()->status, $reseller->fresh()->status]);
        $this->putJson(self::API."/users/{$me->id}/status", ['active' => false])->assertStatus(409);

        $router = Router::create(['name' => 'R1', 'host' => '10.0.0.1', 'api_port' => 8728, 'username' => 'x', 'password' => 'y', 'is_active' => true]);
        $this->putJson(self::API."/network/routers/{$router->id}/status", ['active' => false])->assertOk();
        $this->assertFalse($router->fresh()->is_active);
        $this->putJson(self::API."/network/routers/{$router->id}/status", ['active' => true])->assertOk();
        Queue::assertPushed(PollRouter::class, 1);

        $olt = NetworkDevice::create(['name' => 'O1', 'type' => 'olt', 'host' => '10.0.0.2', 'snmp_port' => 161, 'community' => 'public', 'is_active' => true]);
        $this->putJson(self::API."/network/devices/{$olt->id}/status", ['active' => false])->assertOk();
        $this->assertFalse($olt->fresh()->is_active);
        $this->putJson(self::API."/network/devices/{$olt->id}/status", ['active' => true])->assertOk();
        Queue::assertPushed(PollDevice::class, 1);

        $this->as('support');
        $this->putJson(self::API."/users/{$seller->id}/status", ['active' => true])->assertForbidden();
        $this->putJson(self::API."/network/routers/{$router->id}/status", ['active' => false])->assertForbidden();
    }

    public function test_open_outage_text_can_be_changed(): void
    {
        $this->as('super_admin');
        $outage = Outage::create(['kind' => 'fault', 'title' => 'Old', 'scope_type' => 'area', 'scope' => ['id' => 1], 'scope_label' => 'X', 'starts_at' => now()]);
        $body = ['kind' => 'planned', 'title' => 'New', 'message' => null, 'expected_at' => now()->addHours(2)->toIso8601String()];
        $this->putJson(self::API."/outages/{$outage->id}", $body)->assertOk();
        $this->assertSame(['planned', 'New'], [$outage->fresh()->kind, $outage->fresh()->title]);
        $this->putJson(self::API."/outages/{$outage->id}", ['expected_at' => now()->subDay()->toIso8601String()] + $body)->assertUnprocessable();
        $outage->update(['resolved_at' => now()]);
        $this->putJson(self::API."/outages/{$outage->id}", $body)->assertNotFound();
    }
}
