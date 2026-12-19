<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** ফেজ ১ ধাপ ২: Branch/Zone/Area, কোম্পানি, ইউজার ও রোল, অডিট লগ */
class StudioSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function user(string $role, array $attributes = []): User
    {
        return User::factory()->create($attributes)->assignRole($role);
    }

    private function actingAsRole(string $role, array $attributes = []): User
    {
        $user = $this->user($role, $attributes);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function branch(string $code = 'HQ'): Branch
    {
        return Branch::create(['code' => $code, 'name' => "Branch {$code}"]);
    }

    private function userPayload(array $override = []): array
    {
        return $override + [
            'name' => 'নতুন ইউজার', 'mobile' => '01711111111', 'email' => null,
            'role' => 'support', 'status' => 'active', 'password' => 'secret123',
        ];
    }

    // ── অনুমতি ─────────────────────────────────────────────

    public function test_guests_and_other_panels_are_rejected(): void
    {
        $this->getJson(self::API.'/users')->assertUnauthorized();
        // লগিন ছাড়া id আছে কি না বোঝা যাবে না (binding এর আগে 401)
        $this->putJson(self::API.'/users/999', [])->assertUnauthorized();

        $this->actingAsRole('technician');
        $this->getJson(self::API.'/users')->assertForbidden();
    }

    public function test_permissions_are_enforced_per_role(): void
    {
        $this->actingAsRole('support');
        $this->getJson(self::API.'/locations')->assertOk();
        $this->postJson(self::API.'/branches', ['code' => 'A', 'name' => 'A'])->assertForbidden();
        $this->getJson(self::API.'/users')->assertForbidden();
        $this->getJson(self::API.'/audit-logs')->assertForbidden();
        $this->putJson(self::API.'/settings/company', ['name' => 'X'])->assertForbidden();

        $this->actingAsRole('manager');
        $this->getJson(self::API.'/users')->assertOk();
        $this->postJson(self::API.'/users', $this->userPayload())->assertForbidden();
    }

    public function test_me_returns_permissions_including_super_admin(): void
    {
        $this->actingAsRole('super_admin');
        $this->assertContains('users.manage', $this->getJson(self::API.'/auth/me')->assertOk()->json('data.permissions'));
    }

    public function test_seeder_keeps_customised_permissions(): void
    {
        Role::findByName('manager')->syncPermissions(['audit.view']);
        $this->seed(RoleSeeder::class);

        $this->assertSame(['audit.view'], Role::findByName('manager')->permissions->pluck('name')->all());
    }

    // ── Branch / Zone / Area ───────────────────────────────

    public function test_location_tree_crud(): void
    {
        $this->actingAsRole('admin');

        $branch = $this->postJson(self::API.'/branches', ['code' => ' hq ', 'name' => 'হেড অফিস', 'lat' => 23.8, 'lng' => 90.4])
            ->assertCreated()->assertJsonPath('data.code', 'HQ')->json('data.id');
        $this->postJson(self::API.'/branches', ['code' => 'HQ', 'name' => 'আরেকটা'])->assertJsonValidationErrors('code');
        $this->postJson(self::API.'/branches', ['code' => 'B2', 'name' => 'x', 'lat' => 23.8])->assertJsonValidationErrors('lng');

        $zone = $this->postJson(self::API.'/zones', ['branch_id' => $branch, 'name' => 'উত্তর'])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/zones', ['branch_id' => $branch, 'name' => 'উত্তর'])->assertJsonValidationErrors('name');

        $area = $this->postJson(self::API.'/areas', ['zone_id' => $zone, 'name' => 'ব্লক ক'])->assertCreated()->json('data.id');
        $sub = $this->postJson(self::API.'/areas', ['zone_id' => $zone, 'parent_id' => $area, 'name' => 'রোড ১'])->assertCreated()->json('data.id');
        // এক স্তরের বেশি নয়
        $this->postJson(self::API.'/areas', ['zone_id' => $zone, 'parent_id' => $sub, 'name' => 'বাসা'])->assertJsonValidationErrors('parent_id');
        $this->postJson(self::API.'/areas', ['zone_id' => $zone, 'name' => 'ব্লক ক'])->assertJsonValidationErrors('name');

        $this->putJson(self::API."/areas/{$sub}", ['name' => 'রোড ২', 'is_coverage' => false, 'status' => 'inactive'])->assertOk();

        $this->getJson(self::API.'/locations')->assertOk()
            ->assertJsonPath('data.0.zones.0.areas.0.children.0.name', 'রোড ২')
            ->assertJsonPath('data.0.zones.0.areas.0.children.0.is_coverage', false)
            ->assertJsonCount(1, 'data.0.zones.0.areas');

        // ভেতরে কিছু থাকলে মোছা যাবে না
        $this->deleteJson(self::API."/branches/{$branch}")->assertStatus(409);
        $this->deleteJson(self::API."/zones/{$zone}")->assertStatus(409);
        $this->deleteJson(self::API."/areas/{$area}")->assertStatus(409);

        foreach (["areas/{$sub}", "areas/{$area}", "zones/{$zone}", "branches/{$branch}"] as $path) {
            $this->deleteJson(self::API."/{$path}")->assertOk();
        }
        $this->assertDatabaseCount('branches', 0);
    }

    public function test_area_with_customers_cannot_be_deleted(): void
    {
        $this->actingAsRole('admin');
        $zone = Zone::create(['branch_id' => $this->branch()->id, 'name' => 'Z']);
        $area = Area::create(['zone_id' => $zone->id, 'name' => 'A']);
        Customer::create(['code' => 'C1', 'name' => 'C', 'mobile' => '01700000000', 'area_id' => $area->id]);

        $this->deleteJson(self::API."/areas/{$area->id}")->assertStatus(409);
        $this->getJson(self::API.'/locations')->assertJsonPath('data.0.zones.0.areas.0.customers_count', 1);
    }

    public function test_branch_bound_user_is_limited_to_own_branch(): void
    {
        [$own, $other] = [$this->branch('A'), $this->branch('B')];
        $zone = Zone::create(['branch_id' => $other->id, 'name' => 'Z']);
        $outsider = $this->user('support', ['branch_id' => $other->id]);
        $this->actingAsRole('admin', ['branch_id' => $own->id]);

        $this->getJson(self::API.'/locations')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
        $this->postJson(self::API.'/branches', ['code' => 'C', 'name' => 'C'])->assertForbidden();
        $this->deleteJson(self::API."/branches/{$own->id}")->assertForbidden();
        $this->postJson(self::API.'/zones', ['branch_id' => $other->id, 'name' => 'X'])->assertForbidden();
        $this->putJson(self::API."/zones/{$zone->id}", ['name' => 'X'])->assertForbidden();
        $this->postJson(self::API.'/zones', ['branch_id' => $own->id, 'name' => 'X'])->assertCreated();

        $this->getJson(self::API.'/users')->assertJsonPath('meta.total', 1);
        $this->putJson(self::API."/users/{$outsider->id}", $this->userPayload())->assertForbidden();
        // অন্য ব্রাঞ্চ দিলেও নিজের ব্রাঞ্চেই তৈরি হবে
        $this->postJson(self::API.'/users', $this->userPayload(['branch_id' => $other->id]))
            ->assertCreated()->assertJsonPath('data.branch_id', $own->id);
    }

    // ── কোম্পানি ───────────────────────────────────────────

    public function test_company_settings_and_public_endpoint(): void
    {
        $this->actingAsRole('admin');
        $this->putJson(self::API.'/settings/company', ['name' => 'আমার ISP', 'phone' => '0171', 'btrc_license' => 'L-1'])->assertOk();
        $this->putJson(self::API.'/settings/company', ['name' => 'আমার ISP', 'facebook_url' => 'javascript:alert(1)'])
            ->assertJsonValidationErrors('facebook_url');
        $this->putJson(self::API.'/settings/company', ['name' => ''])->assertJsonValidationErrors('name');

        $public = $this->getJson('/api/v1/public/company')->assertOk()->assertJsonPath('data.name', 'আমার ISP')->json('data');
        $this->assertArrayNotHasKey('btrc_license', $public);

        // না বদলালে নতুন অডিট এন্ট্রি হবে না
        $count = AuditLog::where('action', 'settings_updated')->count();
        $this->putJson(self::API.'/settings/company', ['name' => 'আমার ISP'])->assertOk();
        $this->assertSame($count, AuditLog::where('action', 'settings_updated')->count());
    }

    public function test_company_logo(): void
    {
        Storage::fake('local');
        $this->actingAsRole('admin');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $this->get('/api/v1/public/company/logo')->assertNotFound();
        $this->postJson(self::API.'/settings/company/logo', ['logo' => UploadedFile::fake()->createWithContent('x.svg', '<svg/>')])
            ->assertJsonValidationErrors('logo');
        $this->postJson(self::API.'/settings/company/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.png', $png)])
            ->assertOk()->assertJsonPath('success', true);
        $this->assertNotNull($this->getJson('/api/v1/public/company')->json('data.logo_version'));
        $this->get('/api/v1/public/company/logo')->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->deleteJson(self::API.'/settings/company/logo')->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_encrypted_settings_are_not_cached_in_plain_text(): void
    {
        Setting::put('sms', 'api_key', 'top-secret', encrypted: true);

        $this->assertSame('top-secret', Setting::get('sms', 'api_key'));
        $this->assertStringNotContainsString('top-secret', serialize(Cache::get('settings.raw')));
    }

    // ── ইউজার ──────────────────────────────────────────────

    public function test_user_lifecycle(): void
    {
        $this->actingAsRole('admin');

        $id = $this->postJson(self::API.'/users', $this->userPayload(['mobile' => '+88 01711-111111']))
            ->assertCreated()->assertJsonPath('data.mobile', '01711111111')->assertJsonPath('data.role', 'support')
            ->assertJsonMissingPath('data.password')->json('data.id');
        $this->postJson(self::API.'/users', $this->userPayload())->assertJsonValidationErrors('mobile');
        $this->postJson(self::API.'/users', $this->userPayload(['mobile' => '12345']))->assertJsonValidationErrors('mobile');
        $this->postJson(self::API.'/users', $this->userPayload(['mobile' => '01722222222', 'password' => 'short']))->assertJsonValidationErrors('password');
        $this->postJson(self::API.'/users', $this->userPayload(['role' => 'technician', 'mobile' => null, 'email' => 'a@b.co']))
            ->assertJsonValidationErrors('mobile');

        $this->putJson(self::API."/users/{$id}", $this->userPayload(['role' => 'technician', 'status' => 'inactive']))
            ->assertOk()->assertJsonPath('data.panel', 'staff')->assertJsonPath('data.status', 'inactive');

        $this->putJson(self::API."/users/{$id}/password", ['password' => 'changed123'])->assertOk();
        $this->assertTrue(Hash::check('changed123', User::find($id)->password));

        $this->deleteJson(self::API."/users/{$id}")->assertOk();
        $this->assertSoftDeleted('users', ['id' => $id]);
        // একই মোবাইলে আবার ইউজার বানানো যায়
        $this->postJson(self::API.'/users', $this->userPayload())->assertCreated();
    }

    public function test_admin_cannot_escalate_privileges(): void
    {
        $super = $this->user('super_admin');
        $this->actingAsRole('admin');

        $this->postJson(self::API.'/users', $this->userPayload(['role' => 'super_admin']))->assertJsonValidationErrors('role');
        $this->putJson(self::API."/users/{$super->id}", $this->userPayload())->assertForbidden();
        $this->putJson(self::API."/users/{$super->id}/password", ['password' => 'hacked123'])->assertForbidden();
        $this->deleteJson(self::API."/users/{$super->id}/two-factor")->assertForbidden();
        $this->deleteJson(self::API."/users/{$super->id}")->assertForbidden();
        $role = Role::findByName('support');
        $this->putJson(self::API."/roles/{$role->id}/permissions", ['permissions' => ['users.manage']])->assertForbidden();

        // ইউজার ম্যানেজ করতে পারা ম্যানেজারও নিজের চেয়ে বেশি অনুমতির এডমিনকে ছুঁতে পারবে না
        Role::findByName('manager')->givePermissionTo('users.manage');
        $admin = $this->user('admin');
        $this->actingAsRole('manager');
        $this->putJson(self::API."/users/{$admin->id}/password", ['password' => 'hacked123'])->assertForbidden();
        $this->postJson(self::API.'/users', $this->userPayload(['role' => 'admin']))->assertJsonValidationErrors('role');
        $this->postJson(self::API.'/users', $this->userPayload(['role' => 'support']))->assertCreated();
    }

    public function test_user_cannot_lock_or_promote_self(): void
    {
        $me = $this->actingAsRole('admin');

        $this->putJson(self::API."/users/{$me->id}", $this->userPayload(['role' => 'super_admin', 'status' => 'inactive']))->assertOk();
        $me = User::find($me->id);
        $this->assertTrue($me->hasRole('admin'));
        $this->assertTrue($me->isActive());

        $this->deleteJson(self::API."/users/{$me->id}")->assertStatus(409);
        $this->putJson(self::API."/users/{$me->id}/password", ['password' => 'changed123'])->assertStatus(409);
    }

    public function test_reseller_user_gets_reseller_record(): void
    {
        $this->actingAsRole('admin');
        $reseller = ['name' => 'রহিম নেট', 'commission_type' => 'percent', 'commission_value' => 10, 'credit_limit' => 5000];

        $this->postJson(self::API.'/users', $this->userPayload(['role' => 'reseller']))->assertJsonValidationErrors('reseller.name');
        $this->postJson(self::API.'/users', $this->userPayload(['role' => 'reseller', 'reseller' => ['commission_value' => 150] + $reseller]))
            ->assertJsonValidationErrors('reseller.commission_value');
        $id = $this->postJson(self::API.'/users', $this->userPayload(['role' => 'reseller', 'reseller' => $reseller]))
            ->assertCreated()->assertJsonPath('data.reseller.name', 'রহিম নেট')->json('data.id');
        $this->putJson(self::API."/users/{$id}", $this->userPayload(['role' => 'support']))->assertJsonValidationErrors('role');

        $record = User::find($id)->reseller;
        $record->update(['balance' => 100]);
        $this->deleteJson(self::API."/users/{$id}")->assertStatus(409);
        $record->update(['balance' => 0]);
        $this->deleteJson(self::API."/users/{$id}")->assertOk();
        $this->assertSoftDeleted('resellers', ['id' => $record->id]);
    }

    public function test_password_reset_ends_other_sessions(): void
    {
        $origin = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];
        $target = $this->user('support');

        $this->postJson(self::API.'/auth/login', ['login' => $target->mobile, 'password' => 'password'], $origin)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson(self::API.'/auth/me', $origin)->assertOk();

        $target->fresh()->forceFill(['password' => 'changed123'])->saveQuietly();
        $this->app['auth']->forgetGuards();
        $this->getJson(self::API.'/auth/me', $origin)->assertUnauthorized();
    }

    // ── রোল ────────────────────────────────────────────────

    public function test_super_admin_updates_role_permissions(): void
    {
        $this->actingAsRole('super_admin');
        $support = Role::findByName('support');

        $this->putJson(self::API."/roles/{$support->id}/permissions", ['permissions' => ['users.manage']])
            ->assertOk()->assertJsonPath('data.permissions', ['users.manage', 'users.view']); // manage → view অটো
        $this->putJson(self::API."/roles/{$support->id}/permissions", ['permissions' => ['nope']])->assertUnprocessable();
        $super = Role::findByName('super_admin');
        $this->putJson(self::API."/roles/{$super->id}/permissions", ['permissions' => []])->assertStatus(409);
        $this->getJson(self::API.'/roles')->assertOk()->assertJsonPath('data.roles.0.users_count', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role_permissions_updated', 'auditable_id' => $support->id]);
    }

    // ── অডিট লগ ───────────────────────────────────────────

    public function test_audit_log_viewer_filters_and_masks(): void
    {
        $me = $this->actingAsRole('admin');
        $id = $this->postJson(self::API.'/users', $this->userPayload())->json('data.id');
        $this->deleteJson(self::API."/users/{$id}")->assertOk();

        $rows = $this->getJson(self::API."/audit-logs?filter[type]=user&filter[user_id]={$me->id}&filter[action]=created")
            ->assertOk()->assertJsonPath('meta.total', 1)->json('data');
        $this->assertSame('নতুন ইউজার', $rows[0]['subject']); // মুছে ফেলা ইউজারের নামও দেখায়
        $this->assertSame('***', $rows[0]['new_values']['password']);

        $today = now()->toDateString();
        $this->assertGreaterThan(0, $this->getJson(self::API."/audit-logs?filter[from]={$today}&filter[to]={$today}")->json('meta.total'));
        $this->getJson(self::API.'/audit-logs?filter[to]=2020-01-01')->assertJsonPath('meta.total', 0);
        $this->getJson(self::API.'/audit-logs?filter[type]=bad')->assertUnprocessable();
        $this->assertContains('created', $this->getJson(self::API.'/audit-logs/options')->assertOk()->json('data.actions'));
    }
}
