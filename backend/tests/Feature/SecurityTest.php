<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\LoginActivity;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** ধাপ ২: লগিন ইতিহাস, অনলাইন ইউজার ও জোর করে লগআউট, জোন/এলাকার সীমা, ইউজারভিত্তিক অনুমতি */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private const ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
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

    private function customer(Zone $zone, ?Area $area = null, string $mobile = '01711111111'): Customer
    {
        return Customer::create(['code' => 'C-'.substr($mobile, -4), 'name' => 'কাস্টমার '.$mobile, 'mobile' => $mobile,
            'branch_id' => $zone->branch_id, 'zone_id' => $zone->id, 'area_id' => $area?->id, 'status' => 'active']);
    }

    // ── লগিন ইতিহাস ─────────────────────────────────────────

    public function test_login_attempts_are_recorded(): void
    {
        $user = $this->user('support', ['mobile' => '01700000001', 'password' => Hash::make('secret123')]);
        $this->postJson('/api/v1/studio/auth/login', ['login' => '01700000001', 'password' => 'wrong'], self::ORIGIN)->assertUnprocessable();
        $this->postJson('/api/v1/studio/auth/login', ['login' => '01799999999', 'password' => 'wrong'], self::ORIGIN)->assertUnprocessable();
        $this->postJson('/api/v1/staff/auth/login', ['login' => '01700000001', 'password' => 'secret123'], self::ORIGIN)->assertForbidden(); // ভুল প্যানেল
        $this->postJson('/api/v1/studio/auth/login', ['login' => '01700000001', 'password' => 'secret123'], self::ORIGIN)->assertOk();
        $this->app['auth']->forgetGuards();
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/customer/auth/login', ['login' => 'C-404', 'password' => 'x'], self::ORIGIN);
        }

        $rows = LoginActivity::orderBy('id')->get();
        $this->assertSame(['failed', 'failed', 'denied', 'success', 'failed', 'failed', 'failed', 'failed', 'failed', 'throttled'], $rows->pluck('status')->all());
        $this->assertSame([$user->id, null, $user->id, $user->id], $rows->take(4)->pluck('user_id')->all());
        $this->assertSame(['studio', 'studio', 'staff', 'studio', 'portal'], $rows->take(5)->pluck('panel')->all());
        $this->assertSame('01799999999', $rows[1]->login);

        $this->actingAsRole('admin');
        $this->getJson(self::API.'/login-activities?filter[status]=failed')->assertOk()->assertJsonPath('meta.total', 7);
        $this->getJson(self::API.'/login-activities?filter[user_id]='.$user->id)->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.status', 'success')->assertJsonPath('data.0.user.name', $user->name);
        $this->getJson(self::API.'/login-activities?filter[panel]=portal')->assertOk()->assertJsonPath('meta.total', 6);

        $this->actingAs($user, 'web'); // নিজের লগিন সবাই দেখে, অন্যদের নয়
        $this->getJson(self::API.'/my-logins')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson(self::API.'/login-activities')->assertForbidden();
    }

    public function test_branch_admin_sees_only_own_branch_logins(): void
    {
        $other = Branch::create(['code' => 'B2', 'name' => 'Branch 2']);
        $mine = $this->user('support', ['branch_id' => $this->branch->id]);
        $theirs = $this->user('support', ['branch_id' => $other->id]);
        LoginActivity::create(['panel' => 'studio', 'user_id' => $mine->id, 'status' => 'success']);
        LoginActivity::create(['panel' => 'studio', 'user_id' => $theirs->id, 'status' => 'success']);
        LoginActivity::create(['panel' => 'studio', 'login' => 'unknown', 'status' => 'failed']);

        $this->actingAsRole('admin', ['branch_id' => $this->branch->id]);
        $this->getJson(self::API.'/login-activities')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.user.id', $mine->id);
    }

    // ── অনলাইন ইউজার ও জোর করে লগআউট ─────────────────────────

    public function test_online_users_and_force_logout(): void
    {
        $admin = $this->actingAsRole('admin');
        $support = $this->user('support', ['remember_token' => 'old-token']);
        $boss = $this->user('super_admin');
        $session = fn (string $id, User $user, int $ago = 60) => DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'ip_address' => '10.0.0.5', 'payload' => '',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
            'last_activity' => now()->subSeconds($ago)->getTimestamp(),
        ]);
        $session('s-support-1', $support);
        $session('s-support-2', $support, 300);
        $session('s-boss', $boss);
        $session('s-old', $support, 3 * 3600); // সেশনের মেয়াদ (১২০ মিনিট) পার
        DB::table('sessions')->insert(['id' => 'guest', 'user_id' => null, 'payload' => '', 'last_activity' => now()->getTimestamp()]);

        $rows = collect($this->getJson(self::API.'/sessions')->assertOk()->json('data'));
        $this->assertCount(3, $rows);
        $this->assertSame('Chrome · Windows', $rows->first()['device']);
        $this->assertFalse(collect($rows->pluck('key'))->contains('s-support-1')); // আসল আইডি বাইরে যায় না
        $this->assertSame([true, true, false], $rows->sortBy('user.id')->pluck('can_logout')->values()->all());

        $this->deleteJson(self::API."/users/{$boss->id}/sessions")->assertForbidden(); // নিজের চেয়ে বড় রোল
        $this->deleteJson(self::API."/users/{$admin->id}/sessions")->assertStatus(409);
        $this->deleteJson(self::API."/users/{$support->id}/sessions")->assertOk()->assertJsonPath('data.sessions', 3);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $support->id)->count());
        $this->assertNotSame('old-token', $support->fresh()->remember_token);
        $this->assertDatabaseHas('audit_logs', ['action' => 'force_logout', 'auditable_id' => $support->id]);

        $this->actingAsRole('support');
        $this->getJson(self::API.'/sessions')->assertForbidden();
    }

    // ── জোন/এলাকার সীমা ─────────────────────────────────────

    public function test_zone_and_area_scoped_user_sees_only_those_customers(): void
    {
        $zoneA = Zone::create(['branch_id' => $this->branch->id, 'name' => 'A']);
        $zoneB = Zone::create(['branch_id' => $this->branch->id, 'name' => 'B']);
        $areaB1 = Area::create(['zone_id' => $zoneB->id, 'name' => 'B1']);
        $subB1 = Area::create(['zone_id' => $zoneB->id, 'parent_id' => $areaB1->id, 'name' => 'B1-ক']);
        $areaB2 = Area::create(['zone_id' => $zoneB->id, 'name' => 'B2']);
        $inA = $this->customer($zoneA, null, '01711111111');
        $inB1 = $this->customer($zoneB, $subB1, '01722222222');
        $inB2 = $this->customer($zoneB, $areaB2, '01733333333');

        $this->actingAsRole('admin');
        $user = $this->postJson(self::API.'/users', [
            'name' => 'জোন স্টাফ', 'mobile' => '01755555555', 'role' => 'support', 'status' => 'active', 'password' => 'secret123',
            'branch_id' => $this->branch->id, 'scope_zone_ids' => [$zoneA->id], 'scope_area_ids' => [$areaB1->id],
        ])->assertCreated()->assertJsonPath('data.scope_zone_ids', [$zoneA->id])->assertJsonPath('data.scope_area_ids', [$areaB1->id])->json('data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'scopes_changed', 'auditable_id' => $user['id']]);

        $this->actingAs(User::find($user['id']), 'web');
        $ids = collect($this->getJson(self::API.'/customers?per_page=50')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
        $this->assertSame([$inA->id, $inB1->id], $ids); // সাব-এলাকাও
        $this->getJson(self::API."/customers/{$inB2->id}")->assertNotFound();
        $options = $this->getJson(self::API.'/customers/options')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$zoneA->id, $zoneB->id], array_column($options['zones'], 'id'));
        $this->assertEqualsCanonicalizing([$areaB1->id, $subB1->id], array_column($options['areas'], 'id'));

        $body = ['name' => 'নতুন', 'mobile' => '01766666666', 'address' => 'ঢাকা', 'branch_id' => $this->branch->id];
        $this->postJson(self::API.'/customers', $body + ['zone_id' => $zoneB->id, 'area_id' => $areaB2->id])->assertUnprocessable()
            ->assertJsonValidationErrors('zone_id');
        $this->postJson(self::API.'/customers', $body + ['zone_id' => $zoneB->id, 'area_id' => $areaB1->id])->assertCreated();
        $file = UploadedFile::fake()->createWithContent('c.csv', "name,mobile\nক,01777777777\n");
        $this->postJson(self::API.'/customers/import', ['file' => $file, 'commit' => false])->assertForbidden();
    }

    public function test_scoped_user_cannot_create_broader_users(): void
    {
        $zoneA = Zone::create(['branch_id' => $this->branch->id, 'name' => 'A']);
        $zoneB = Zone::create(['branch_id' => $this->branch->id, 'name' => 'B']);
        $other = Branch::create(['code' => 'B2', 'name' => 'Branch 2']);
        $farZone = Zone::create(['branch_id' => $other->id, 'name' => 'দূরের']);

        $this->actingAsRole('admin');
        $base = ['name' => 'X', 'role' => 'support', 'status' => 'active', 'password' => 'secret123', 'branch_id' => $this->branch->id];
        $this->postJson(self::API.'/users', $base + ['mobile' => '01700000011', 'scope_zone_ids' => [$farZone->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('scope_zone_ids'); // অন্য ব্রাঞ্চের জোন
        $scoped = $this->postJson(self::API.'/users', ['role' => 'admin'] + $base + ['mobile' => '01700000012', 'scope_zone_ids' => [$zoneA->id]])
            ->assertCreated()->json('data.id');
        $wide = $this->postJson(self::API.'/users', $base + ['mobile' => '01700000013'])->assertCreated()->json('data.id');

        $this->actingAs(User::find($scoped), 'web'); // জোন A তে সীমিত এডমিন
        $this->postJson(self::API.'/users', $base + ['mobile' => '01700000014'])->assertUnprocessable(); // সীমাহীন
        $this->postJson(self::API.'/users', $base + ['mobile' => '01700000015', 'scope_zone_ids' => [$zoneB->id]])->assertUnprocessable();
        $this->postJson(self::API.'/users', $base + ['mobile' => '01700000016', 'scope_zone_ids' => [$zoneA->id]])->assertCreated();
        $this->putJson(self::API."/users/{$wide}", $base + ['mobile' => '01700000013'])->assertForbidden(); // পুরো ব্রাঞ্চের ইউজার
        $options = $this->getJson(self::API.'/users/options')->assertOk()->json('data');
        $this->assertSame([$zoneA->id], array_column($options['zones'], 'id'));
    }

    // ── ইউজারভিত্তিক বাড়তি অনুমতি ─────────────────────────────

    public function test_extra_permissions_per_user(): void
    {
        $this->actingAsRole('admin');
        $payload = ['name' => 'সাপোর্ট', 'mobile' => '01700000021', 'role' => 'support', 'status' => 'active', 'password' => 'secret123'];
        $id = $this->postJson(self::API.'/users', $payload + ['permissions' => ['billing.collect', 'reports.view']])->assertCreated()
            ->assertJsonPath('data.permissions', ['billing.collect', 'reports.view'])->json('data.id');
        $support = User::find($id);
        $this->assertTrue($support->can('billing.collect'));
        $this->assertTrue($support->can('billing.view')); // রোল থেকে
        $this->assertDatabaseHas('audit_logs', ['action' => 'permissions_changed', 'auditable_id' => $id]);

        $this->actingAs($support, 'web');
        $this->getJson('/api/v1/studio/auth/me')->assertOk()->assertJsonFragment(['billing.collect']);

        // স্টাফ রোলে বাড়তি অনুমতি থাকে না
        $this->actingAsRole('admin');
        $staff = $this->postJson(self::API.'/users', ['name' => 'কালেক্টর', 'mobile' => '01700000022', 'role' => 'collector', 'status' => 'active',
            'password' => 'secret123', 'permissions' => ['customers.manage']])->assertCreated()->json('data');
        $this->assertSame([], $staff['permissions']);

        // ম্যানেজার (ইউজার বানাতে পারে ধরে) নিজের নেই এমন অনুমতি দিতে পারে না, আর এমন অনুমতিওয়ালা ইউজার বদলাতেও পারে না
        Role::findByName('manager')->givePermissionTo('users.manage');
        $this->actingAsRole('manager');
        $this->postJson(self::API.'/users', ['mobile' => '01700000023', 'permissions' => ['backup.manage']] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('permissions');
        $this->postJson(self::API.'/users', ['mobile' => '01700000024', 'permissions' => ['reports.view']] + $payload)->assertCreated();
        $this->actingAsRole('admin');
        $this->putJson(self::API."/users/{$id}", ['mobile' => '01700000021', 'permissions' => ['audit.view']] + $payload)->assertOk();
        $this->actingAsRole('manager');
        $this->putJson(self::API."/users/{$id}", $payload + ['mobile' => '01700000021'])->assertForbidden();
        $this->assertFalse(collect($this->getJson(self::API.'/users?per_page=50')->json('data'))->firstWhere('id', $id)['can_manage']);
    }
}
