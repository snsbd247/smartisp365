<?php

namespace Tests\Feature;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\User;
use App\Modules\Notification\Models\Alert;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;
use App\Modules\Olt\Services\Cli\CliConnector;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeCli;
use Tests\TestCase;

/** ধাপ ৯: ONU authorize / deregister / VLAN — OLT এর কমান্ড লাইনে (Telnet) কমান্ড পাঠানো */
class OltCliTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio/network';

    private FakeCli $cli;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->cli = new FakeCli;
        $this->app->instance(CliConnector::class, $this->cli);
        $this->login('admin');
    }

    private function login(string $role): User
    {
        $user = User::factory()->create()->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function olt(array $extra = []): NetworkDevice
    {
        return NetworkDevice::create($extra + ['type' => 'olt', 'name' => 'OLT-1', 'host' => '10.0.1.1', 'community' => 'public', 'profile' => 'cdata_epon'])->refresh();
    }

    private function onu(NetworkDevice $device): Onu
    {
        return Onu::create(['network_device_id' => $device->id, 'port' => 'EPON0/2', 'onu_no' => 5, 'snmp_index' => 1, 'ident' => 'aabbccddeeff',
            'mac' => 'AA:BB:CC:DD:EE:FF', 'name' => 'rahim', 'status' => 'online']);
    }

    public function test_telnet_login_is_saved_encrypted_and_hidden(): void
    {
        $body = ['type' => 'olt', 'name' => 'OLT-1', 'host' => '10.0.1.1', 'snmp_port' => 161, 'snmp_version' => '2c', 'community' => 'public', 'profile' => 'cdata_epon',
            'cli' => ['host' => '10.0.1.1', 'port' => 23, 'user' => 'admin', 'password' => 'telnet-secret', 'enable' => 'enable-secret']];
        $res = $this->postJson(self::API.'/devices', $body)->assertCreated()->assertJsonPath('data.can_command', true)
            ->assertJsonPath('data.cli.user', 'admin')->assertJsonPath('data.cli.has_password', true)->assertJsonPath('data.cli.has_enable', true);
        $this->assertStringNotContainsString('telnet-secret', $res->getContent());
        $device = NetworkDevice::findOrFail($res->json('data.id'));
        $this->assertStringNotContainsString('telnet-secret', (string) $device->getRawOriginal('cli'));
        $this->assertSame('telnet-secret', $device->cli['password']);
        $this->assertStringNotContainsString('telnet-secret', AuditLog::all()->toJson());

        // পাসওয়ার্ডের ঘর খালি রাখলে আগেরটাই থাকে
        $this->putJson(self::API."/devices/{$device->id}", ['cli' => ['host' => '10.0.1.1', 'port' => 2323, 'user' => 'root', 'password' => '']] + $body)->assertOk();
        $this->assertSame(['root', 'telnet-secret', 2323], [$device->refresh()->cli['user'], $device->cli['password'], $device->cli['port']]);

        // switch এ কমান্ড লাইন রাখা হয় না
        $this->putJson(self::API."/devices/{$device->id}", ['type' => 'switch', 'profile' => null] + $body)->assertOk()->assertJsonPath('data.can_command', false);
        $this->assertNull($device->refresh()->cli);
    }

    public function test_commands_are_previewed_before_they_are_sent(): void
    {
        $device = $this->olt(['cli' => ['user' => 'admin', 'password' => 'pw']]);
        $onu = $this->onu($device);

        $this->postJson(self::API."/devices/{$device->id}/onu-command", ['action' => 'vlan', 'onu_id' => $onu->id, 'vlan' => 100, 'preview' => true])
            ->assertOk()->assertJsonPath('data.commands', ['enable', 'config', 'interface epon 0/2', 'onu 5 service 1 gemport 1 vlan 100', 'exit', 'exit']);
        $this->assertSame([], $this->cli->sent); // preview এ কিছু পাঠানো হয় না

        // ঘর বাকি থাকলে পাঠানো হয় না
        $this->postJson(self::API."/devices/{$device->id}/onu-command", ['action' => 'vlan', 'onu_id' => $onu->id])
            ->assertStatus(409)->assertJsonPath('message', 'এই ঘরগুলো পূরণ করুন: vlan');
        $this->postJson(self::API."/devices/{$device->id}/onu-command", ['action' => 'authorize', 'pon' => '2', 'onu' => '6', 'preview' => true])
            ->assertStatus(409)->assertJsonPath('message', 'এই ঘরগুলো পূরণ করুন: sn, name');

        // একটা ঘরে অন্য কমান্ড লিখে পাঠানো যায় না
        $this->postJson(self::API."/devices/{$device->id}/onu-command", ['action' => 'authorize', 'pon' => '2', 'onu' => '6', 'sn' => 'CDAT0001', 'name' => "rahim\nreload", 'preview' => true])
            ->assertOk()->assertJsonPath('data.commands.4', 'onu 6 description rahimreload');
    }

    public function test_a_vlan_command_is_sent_to_the_olt_and_the_answer_is_kept(): void
    {
        $device = $this->olt(['cli' => ['user' => 'admin', 'password' => 'pw', 'enable' => 'en-pw']]);
        $onu = $this->onu($device);
        $this->cli->replies = ['Username:', 'Password:', 'OLT>', 'Password:', 'OLT#', 'OLT(config)#', 'OLT(config-epon)#', 'OK OLT(config-epon)#', 'OLT(config)#', 'OLT#'];

        $this->postJson(self::API."/devices/{$device->id}/onu-command", ['action' => 'vlan', 'onu_id' => $onu->id, 'vlan' => 100])
            ->assertOk()->assertJsonPath('message', 'কমান্ড পাঠানো হচ্ছে। এক মিনিটের মধ্যে ফল দেখা যাবে।');

        $this->assertSame(['admin', 'pw', 'enable', 'en-pw', 'config', 'interface epon 0/2', 'onu 5 service 1 gemport 1 vlan 100', 'exit', 'exit'], $this->cli->sent);
        $this->assertTrue($this->cli->closed);
        $result = $this->getJson(self::API."/devices/{$device->id}/onu-command")->assertOk()->json('data');
        $this->assertSame(['vlan', $onu->id, null], [$result['action'], $result['onu_id'], $result['error']]);
        $this->assertStringContainsString('onu 5 service 1 gemport 1 vlan 100', $result['transcript']);
        $this->assertSame(0, Alert::count());
        $this->assertSame('onu_command', AuditLog::latest('id')->first()->action);
    }

    public function test_an_olt_that_refuses_the_command_raises_an_alert(): void
    {
        $device = $this->olt(['cli' => ['user' => 'admin', 'password' => 'pw']]);
        $this->cli->replies = ['Username:', 'Password:', 'OLT#', 'OLT(config)#', '% Invalid input at line 1', 'OLT#', 'OLT#', 'OLT#'];

        $this->postJson(self::API."/devices/{$device->id}/onu-command", ['action' => 'deregister', 'pon' => '2', 'onu' => '5', 'mac' => 'AA:BB:CC:DD:EE:FF'])->assertOk();
        $this->assertSame('% Invalid input at line 1', $this->getJson(self::API."/devices/{$device->id}/onu-command")->json('data.error'));
        $this->assertSame(['onu_command_failed', 'warning'], Alert::active()->get(['type', 'severity'])->map(fn ($a) => [$a->type, $a->severity])->first());

        // লগিন না হলেও জানানো হয়
        $this->cli->fail = 'OLT এর কমান্ড লাইনে সংযোগ হয়নি';
        $this->postJson(self::API."/devices/{$device->id}/onu-command", ['action' => 'deregister', 'pon' => '2', 'onu' => '5', 'mac' => 'AA:BB:CC:DD:EE:FF'])->assertOk();
        $this->assertSame('OLT এর কমান্ড লাইনে সংযোগ হয়নি', $this->getJson(self::API."/devices/{$device->id}/onu-command")->json('data.error'));
    }

    public function test_own_commands_and_permissions(): void
    {
        $device = $this->olt(['cli' => ['user' => 'admin', 'password' => 'pw'], 'cli_commands' => ['vlan' => ['configure', 'set onu {onu} vlan {vlan}']]]);
        $this->postJson(self::API."/devices/{$device->id}/onu-command", ['action' => 'vlan', 'pon' => '2', 'onu' => '5', 'vlan' => 200, 'preview' => true])
            ->assertOk()->assertJsonPath('data.commands', ['configure', 'set onu 5 vlan 200']);
        $this->getJson(self::API.'/device-commands')->assertOk()->assertJsonPath('data.needs.vlan', ['slot', 'pon', 'onu', 'vlan'])
            ->assertJsonPath('data.templates.cdata_epon.vlan.0', 'enable');

        // কমান্ড লাইনের তথ্য নেই এমন OLT
        $bare = $this->olt(['name' => 'OLT-2']);
        $this->postJson(self::API."/devices/{$bare->id}/onu-command", ['action' => 'vlan', 'pon' => '2', 'onu' => '5', 'vlan' => 200])->assertStatus(409);

        // ব্র্যান্ডের কমান্ড নেই (custom), নিজেরটাও বসানো নেই
        $custom = $this->olt(['name' => 'OLT-3', 'profile' => 'custom', 'cli' => ['user' => 'admin', 'password' => 'pw']]);
        $this->postJson(self::API."/devices/{$custom->id}/onu-command", ['action' => 'vlan', 'pon' => '2', 'onu' => '5', 'vlan' => 200])
            ->assertStatus(409)->assertJsonPath('message', 'এই ব্র্যান্ডের জন্য কমান্ড বসানো নেই। ডিভাইস এডিট করে নিজের কমান্ড লিখুন।');

        // network.view আছে, manage নেই
        $this->login('support');
        $this->postJson(self::API."/devices/{$device->id}/onu-command", ['action' => 'vlan', 'pon' => '2', 'onu' => '5', 'vlan' => 200])->assertForbidden();
        $this->assertSame([], $this->cli->sent);
    }
}
