<?php

namespace Tests\Feature;

use App\Modules\Core\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** architecture.md §১১: সুপার এডমিন, এডমিন, অ্যাকাউন্ট্যান্ট, লগ অফিসারের 2FA বাধ্যতামূলক */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private const ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        config(['auth.two_factor.mandatory' => true]);
    }

    private function user(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    private function login(User $user): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson(self::API.'/auth/login', ['login' => $user->mobile, 'password' => 'password'], self::ORIGIN)->assertOk();
    }

    private function studio(string $uri): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson(self::API.$uri, self::ORIGIN);
    }

    private function code(string $secret): string
    {
        return app(Google2FA::class)->getCurrentOtp($secret);
    }

    public function test_admin_must_turn_on_two_factor_before_using_studio(): void
    {
        $admin = $this->user('admin');

        $this->login($admin)->assertJsonPath('data.two_factor_mandatory', true)->assertJsonPath('data.two_factor_enabled', false);
        $this->studio('/customers')->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
        $this->studio('/users')->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
        $this->studio('/auth/me')->assertOk()->assertJsonPath('data.two_factor_mandatory', true);

        // সেটআপ → কোড দিয়ে নিশ্চিত → সব খোলা
        $secret = $this->postJson(self::API.'/auth/two-factor/setup', [], self::ORIGIN)->assertOk()->json('data.secret');
        $this->postJson(self::API.'/auth/two-factor/confirm', ['code' => '000000'], self::ORIGIN)->assertStatus(422);
        $this->postJson(self::API.'/auth/two-factor/confirm', ['code' => $this->code($secret)], self::ORIGIN)->assertOk();
        $this->studio('/customers')->assertOk();

        // বাধ্যতামূলক, তাই বন্ধ করা যায় না
        $this->deleteJson(self::API.'/auth/two-factor', ['password' => 'password'], self::ORIGIN)->assertStatus(409);
        $this->assertTrue($admin->fresh()->two_factor_enabled);

        // পরের লগিনে কোড লাগে
        $this->postJson(self::API.'/auth/logout', [], self::ORIGIN)->assertOk();
        $this->login($admin)->assertJsonPath('data.two_factor_required', true);
        $this->postJson(self::API.'/auth/two-factor', ['code' => $this->code($secret)], self::ORIGIN)->assertOk();
        $this->studio('/customers')->assertOk();
    }

    public function test_only_listed_roles_are_forced(): void
    {
        foreach (['super_admin', 'accountant', 'log_officer'] as $role) {
            $this->login($this->user($role))->assertJsonPath('data.two_factor_mandatory', true);
            $this->studio('/dashboard')->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
            $this->postJson(self::API.'/auth/logout', [], self::ORIGIN)->assertOk();
        }

        // ম্যানেজার ও সাপোর্টের জন্য ঐচ্ছিক; চালু করলে বন্ধও করতে পারে
        $manager = $this->user('manager');
        $this->login($manager)->assertJsonPath('data.two_factor_mandatory', false);
        $this->studio('/customers')->assertOk();
        $secret = $this->postJson(self::API.'/auth/two-factor/setup', [], self::ORIGIN)->json('data.secret');
        $this->postJson(self::API.'/auth/two-factor/confirm', ['code' => $this->code($secret)], self::ORIGIN)->assertOk();
        $this->deleteJson(self::API.'/auth/two-factor', ['password' => 'password'], self::ORIGIN)->assertOk();
    }

    public function test_password_change_and_logout_work_during_setup(): void
    {
        $this->login($this->user('accountant'));
        $this->putJson(self::API.'/auth/password', ['current_password' => 'password', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'], self::ORIGIN)->assertOk();
        $this->postJson(self::API.'/auth/logout', [], self::ORIGIN)->assertOk();
    }

    public function test_rule_can_be_switched_off_in_env(): void
    {
        config(['auth.two_factor.mandatory' => false]);
        $this->login($this->user('admin'))->assertJsonPath('data.two_factor_mandatory', false);
        $this->studio('/customers')->assertOk();
    }

    public function test_admin_reset_forces_setup_again(): void
    {
        $accountant = $this->user('accountant');
        $accountant->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_enabled' => true])->saveQuietly();

        $this->actingAs($this->user('super_admin')->forceFill(['two_factor_enabled' => true]), 'web');
        $this->deleteJson(self::API."/users/{$accountant->id}/two-factor")->assertOk();
        $this->assertTrue($accountant->fresh()->needsTwoFactorSetup());
    }

    public function test_console_reset_for_lost_phone(): void
    {
        $super = $this->user('super_admin');
        $super->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_enabled' => true])->saveQuietly();

        $question = "{$super->name} ({$super->mobile}) এর 2FA রিসেট করবেন?";
        $this->artisan('user:reset-two-factor', ['login' => $super->mobile])->expectsConfirmation($question, 'no')->assertFailed();
        $this->assertTrue($super->fresh()->two_factor_enabled);

        $this->artisan('user:reset-two-factor', ['login' => $super->mobile])->expectsConfirmation($question, 'yes')->assertSuccessful();
        $this->assertFalse($super->fresh()->two_factor_enabled);
        $this->assertNull($super->fresh()->two_factor_secret);
        $this->assertDatabaseHas('audit_logs', ['action' => 'two_factor_reset', 'auditable_id' => $super->id]);

        $this->artisan('user:reset-two-factor', ['login' => '01999999999'])->assertFailed();
    }
}
