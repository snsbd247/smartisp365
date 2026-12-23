<?php

namespace Tests\Feature;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Notification\Models\Alert;
use App\Modules\Package\Models\Package;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketCategory;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private Branch $branch;

    private Zone $zone;

    private Area $area;

    private Package $package;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $this->zone = Zone::create(['branch_id' => $this->branch->id, 'name' => 'উত্তরা']);
        $this->area = Area::create(['zone_id' => $this->zone->id, 'name' => 'সেক্টর ১০']);
        $this->package = Package::create(['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000,
            'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        $this->admin = $this->actingAsRole('admin');
    }

    private function actingAsRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function customer(string $name, string $mobile, ?Reseller $reseller = null, ?Area $area = null): Customer
    {
        $area ??= $this->area;
        $id = $this->postJson(self::API.'/customers', ['name' => $name, 'mobile' => $mobile, 'address' => 'ঢাকা', 'branch_id' => $area->zone->branch_id,
            'zone_id' => $area->zone_id, 'area_id' => $area->id, 'reseller_id' => $reseller?->id])->assertCreated()->json('data.id');
        $this->postJson(self::API."/customers/{$id}/services", ['package_id' => $this->package->id, 'username' => 'u'.$mobile, 'password' => 'pppsecret',
            'start_date' => today()->toDateString(), 'first_bill' => 'full'])->assertCreated();

        return Customer::findOrFail($id);
    }

    private function category(string $name): TicketCategory
    {
        return TicketCategory::where('name', $name)->firstOrFail();
    }

    public function test_ticket_lifecycle_in_studio(): void
    {
        $karim = $this->customer('Karim', '01711111111');
        $tech = User::factory()->create(['branch_id' => $this->branch->id, 'name' => 'Tech Tarek'])->assignRole('technician');
        $support = $this->actingAsRole('support', ['branch_id' => $this->branch->id]);

        // ধরন "ইন্টারনেট নেই" → অগ্রাধিকার high → ৬ ঘণ্টা; একটাই কানেকশন, সেটাই বসে
        $res = $this->post(self::API.'/tickets', [
            'customer_id' => $karim->id, 'category_id' => $this->category('ইন্টারনেট নেই')->id, 'description' => 'সকাল থেকে লাইন নেই',
            'assigned_to' => $tech->id, 'files' => [UploadedFile::fake()->image('router.jpg', 40, 40)],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.number', 'TK000001')
            ->assertJsonPath('data.subject', 'ইন্টারনেট নেই')->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.assignee.name', 'Tech Tarek')->assertJsonPath('data.source', 'phone');
        $ticket = Ticket::findOrFail($res->json('data.id'));
        $this->assertSame($karim->area_id, $ticket->area_id);
        $this->assertSame($this->branch->id, $ticket->branch_id);
        $this->assertNotNull($ticket->customer_service_id);
        $this->assertEquals(Carbon::parse('2026-12-10 16:00:00'), $ticket->sla_due_at);
        $this->assertCount(1, $res->json('data.files'));
        $this->assertSame(['created', 'assigned'], collect($res->json('data.timeline'))->pluck('type')->all());
        $this->get(self::API.'/ticket-files/'.$res->json('data.files.0.id'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // অভ্যন্তরীণ মন্তব্য + ছবি
        $this->post(self::API."/tickets/{$ticket->id}/comments", ['body' => 'ONU চেক করতে হবে', 'internal' => 1,
            'files' => [UploadedFile::fake()->image('onu.png', 30, 30)]], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson(self::API."/tickets/{$ticket->id}/comments", [])->assertUnprocessable()->assertJsonValidationErrors('body');

        // সমাধানে নোট বাধ্যতামূলক; খোলা টিকেটে রেটিং নয়
        $this->postJson(self::API."/tickets/{$ticket->id}/rating", ['rating' => 5])->assertStatus(409);
        $this->postJson(self::API."/tickets/{$ticket->id}/status", ['status' => 'in_progress'])->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->postJson(self::API."/tickets/{$ticket->id}/status", ['status' => 'resolved'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->travel(2)->hours();
        $this->postJson(self::API."/tickets/{$ticket->id}/status", ['status' => 'resolved', 'note' => 'ONU বদলানো হয়েছে'])->assertOk()
            ->assertJsonPath('data.status', 'resolved')->assertJsonPath('data.sla_breached', false);
        $this->postJson(self::API."/tickets/{$ticket->id}/rating", ['rating' => 4, 'note' => 'ভালো'])->assertOk()->assertJsonPath('data.rating', 4);
        $this->postJson(self::API."/tickets/{$ticket->id}/status", ['status' => 'in_progress'])->assertUnprocessable(); // সমাধান থেকে সরাসরি কাজে নয়

        // আবার খোলা: কারণ লাগে, রেটিং মুছে যায়, সময়সীমা এখন থেকে নতুন (high → ৬ ঘণ্টা)
        $this->postJson(self::API."/tickets/{$ticket->id}/status", ['status' => 'open'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->travel(1)->day();
        $this->postJson(self::API."/tickets/{$ticket->id}/status", ['status' => 'open', 'note' => 'আবার সমস্যা'])->assertOk()
            ->assertJsonPath('data.rating', null)->assertJsonPath('data.resolved_at', null)->assertJsonPath('data.overdue', false);
        $this->assertEquals(Carbon::parse('2026-12-11 18:00:00'), $ticket->fresh()->sla_due_at);

        // ধরন বদলালে SLA আবার হিসাব (আবার খোলার সময় থেকে): "বিল ও পেমেন্ট" → low → ৭২ ঘণ্টা
        $this->putJson(self::API."/tickets/{$ticket->id}", ['category_id' => $this->category('বিল ও পেমেন্ট')->id, 'priority' => 'low'])->assertOk();
        $this->assertEquals(Carbon::parse('2026-12-14 12:00:00'), $ticket->fresh()->sla_due_at);

        $detail = $this->getJson(self::API."/tickets/{$ticket->id}")->assertOk()->json('data');
        $types = collect($detail['timeline'])->where('kind', 'event')->pluck('type')->all();
        $this->assertSame(['created', 'assigned', 'status', 'status', 'rated', 'status', 'category', 'priority'], $types);
        $comment = collect($detail['timeline'])->firstWhere('kind', 'comment');
        $this->assertTrue($comment['internal']);
        $this->assertCount(1, $comment['files']);
        $this->assertSame($support->id, $ticket->fresh()->created_by);

        // তালিকা, ফিল্টার, সংখ্যা
        $this->getJson(self::API.'/tickets?filter[search]=01711111111')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson(self::API.'/tickets?filter[status]=resolved')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::API."/tickets?filter[assigned]={$tech->id}")->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson(self::API.'/tickets?filter[assigned]=none')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::API."/tickets?filter[customer_id]={$karim->id}&filter[status]=all")->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson(self::API.'/tickets/counts')->assertOk()->assertJson(['data' => ['active' => 1, 'unassigned' => 0, 'overdue' => 0, 'mine' => 0]]);
        $this->getJson(self::API.'/tickets/options')->assertOk()->assertJsonCount(7, 'data.categories')
            ->assertJsonFragment(['name' => 'Tech Tarek', 'panel' => 'staff']);
    }

    public function test_area_ticket_without_customer_and_assign_rules(): void
    {
        $otherBranch = Branch::create(['code' => 'B2', 'name' => 'Branch 2']);
        $outsider = User::factory()->create(['branch_id' => $otherBranch->id])->assignRole('technician');
        $collector = User::factory()->create(['branch_id' => $this->branch->id, 'name' => 'Kalam'])->assignRole('collector');
        $accountant = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('accountant'); // টিকেটের অনুমতি নেই

        $id = $this->postJson(self::API.'/tickets', ['subject' => 'সেক্টর ১০ এ সবার লাইন নেই', 'area_id' => $this->area->id, 'priority' => 'urgent'])
            ->assertCreated()->assertJsonPath('data.customer', null)->assertJsonPath('data.area', 'সেক্টর ১০')->json('data.id');
        $ticket = Ticket::findOrFail($id);
        $this->assertSame([$this->branch->id, $this->zone->id], [$ticket->branch_id, $ticket->zone_id]);
        $this->assertEquals(Carbon::parse('2026-12-10 12:00:00'), $ticket->sla_due_at); // জরুরি = ২ ঘণ্টা

        $this->postJson(self::API."/tickets/{$id}/assign", ['assigned_to' => $outsider->id])->assertUnprocessable()->assertJsonValidationErrors('assigned_to');
        $this->postJson(self::API."/tickets/{$id}/assign", ['assigned_to' => $accountant->id])->assertUnprocessable();
        $this->postJson(self::API."/tickets/{$id}/assign", ['assigned_to' => $collector->id, 'note' => 'জরুরি'])->assertOk()->assertJsonPath('data.assignee.name', 'Kalam');
        $this->postJson(self::API."/tickets/{$id}/assign", ['assigned_to' => null])->assertOk()->assertJsonPath('data.assignee', null);

        // বিষয় বা ধরন লাগে; জোন-এলাকা মিলতে হবে
        $this->postJson(self::API.'/tickets', ['description' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('subject');
        $zone2 = Zone::create(['branch_id' => $this->branch->id, 'name' => 'মিরপুর']);
        $this->postJson(self::API.'/tickets', ['subject' => 'x', 'zone_id' => $zone2->id, 'area_id' => $this->area->id])->assertUnprocessable()->assertJsonValidationErrors('zone_id');

        // জোনে সীমিত ইউজার নিজের সীমার বাইরে খুলতে পারে না, আর সীমার বাইরের টিকেট দেখে না
        $scoped = $this->actingAsRole('support', ['branch_id' => $this->branch->id]);
        $scoped->scopes()->create(['scope_type' => 'zone', 'scope_id' => $zone2->id]);
        $this->postJson(self::API.'/tickets', ['subject' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('zone_id');
        $this->getJson(self::API."/tickets/{$id}")->assertNotFound();
        $this->postJson(self::API.'/tickets', ['subject' => 'মিরপুরে লাইন নেই', 'zone_id' => $zone2->id])->assertCreated();
        $this->getJson(self::API.'/tickets?filter[status]=all')->assertOk()->assertJsonPath('meta.total', 1);

        // অন্য ব্রাঞ্চের ইউজার দেখে না
        $this->actingAsRole('manager', ['branch_id' => $otherBranch->id]);
        $this->getJson(self::API."/tickets/{$id}")->assertNotFound();
        $this->getJson(self::API.'/tickets?filter[status]=all')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_sla_alert_auto_close_and_permissions(): void
    {
        $karim = $this->customer('Karim', '01711111111');
        $id = $this->postJson(self::API.'/tickets', ['customer_id' => $karim->id, 'subject' => 'স্পিড কম', 'priority' => 'high'])->assertCreated()->json('data.id');

        $this->travel(5)->hours();
        $this->artisan('tickets:check')->assertSuccessful();
        $this->assertNull(Ticket::find($id)->sla_breached_at);

        $this->travel(2)->hours(); // ৬ ঘণ্টা পার
        $this->artisan('tickets:check')->assertSuccessful();
        $ticket = Ticket::findOrFail($id);
        $this->assertNotNull($ticket->sla_breached_at);
        $alert = Alert::where('key', "ticket.sla.{$id}")->firstOrFail();
        $this->assertSame(['open', Alert::CRITICAL], [$alert->status, $alert->severity]);
        $this->assertStringContainsString('TK000001', $alert->message);
        $this->artisan('tickets:check')->assertSuccessful(); // দ্বিতীয়বার নতুন অ্যালার্ট নয়
        $this->assertSame(1, Alert::count());
        $this->getJson(self::API.'/tickets/counts')->assertJsonPath('data.overdue', 1);
        $this->getJson(self::API.'/tickets?filter[overdue]=1')->assertJsonPath('meta.total', 1);
        $dashboard = $this->getJson(self::API.'/dashboard')->assertOk()->json('data');
        $this->assertSame(['active' => 1, 'unassigned' => 1, 'overdue' => 1, 'resolved_today' => 0], $dashboard['tickets']);
        $this->assertSame(['tickets_overdue' => 1, 'tickets_unassigned' => 1],
            collect($dashboard['attention'])->whereIn('key', ['tickets_overdue', 'tickets_unassigned'])->pluck('count', 'key')->all());

        // সমাধান হলে অ্যালার্ট ঠিক; ৩ দিন পর নিজে বন্ধ
        $this->postJson(self::API."/tickets/{$id}/status", ['status' => 'resolved', 'note' => 'ঠিক হয়েছে'])->assertOk()->assertJsonPath('data.sla_breached', true);
        $this->assertSame('resolved', $alert->fresh()->status);
        $this->travel(2)->days();
        $this->artisan('tickets:check')->assertSuccessful();
        $this->assertSame('resolved', Ticket::find($id)->status);
        $this->travel(2)->days();
        $this->artisan('tickets:check')->assertSuccessful();
        $this->assertSame('closed', Ticket::find($id)->status);

        // দেরিতে সমাধান, শিডিউলার না চললেও "সময় পার"
        $late = $this->postJson(self::API.'/tickets', ['customer_id' => $karim->id, 'subject' => 'x', 'priority' => 'urgent'])->json('data.id');
        $this->travel(3)->hours();
        $this->postJson(self::API."/tickets/{$late}/status", ['status' => 'closed'])->assertOk()->assertJsonPath('data.sla_breached', true);

        // অনুমতি: অ্যাকাউন্ট্যান্ট টিকেট দেখে না; সাপোর্ট নিয়ম বদলাতে পারে না
        $this->actingAsRole('accountant');
        $this->getJson(self::API.'/tickets')->assertForbidden();
        $this->actingAsRole('support');
        $this->getJson(self::API.'/ticket-settings')->assertOk()->assertJsonPath('data.settings.sla_high', 6);
        $this->putJson(self::API.'/ticket-settings', ['sla_urgent' => 1, 'sla_high' => 4, 'sla_medium' => 12, 'sla_low' => 48, 'auto_close_days' => 0])->assertForbidden();
        $this->postJson(self::API.'/ticket-categories', ['name' => 'নতুন', 'priority' => 'low'])->assertForbidden();

        $this->actingAs($this->admin, 'web');
        $this->putJson(self::API.'/ticket-settings', ['sla_urgent' => 1, 'sla_high' => 4, 'sla_medium' => 12, 'sla_low' => 48, 'auto_close_days' => 0])->assertOk();
        $cat = $this->postJson(self::API.'/ticket-categories', ['name' => 'ক্যাবল কাটা', 'priority' => 'urgent', 'sla_hours' => 3])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/ticket-categories', ['name' => 'ক্যাবল কাটা', 'priority' => 'low'])->assertUnprocessable();
        $t = $this->postJson(self::API.'/tickets', ['subject' => 'x', 'category_id' => $cat, 'area_id' => $this->area->id])->assertCreated()->json('data');
        $this->assertSame('urgent', $t['priority']);
        $this->assertEquals(now()->addHours(3)->toIso8601String(), $t['sla_due_at']); // ধরনের নিজের সময়
        $this->deleteJson(self::API."/ticket-categories/{$cat}")->assertStatus(409);
        $this->putJson(self::API."/ticket-categories/{$cat}", ['name' => 'ক্যাবল কাটা', 'priority' => 'urgent', 'is_active' => false])->assertOk();
        $this->postJson(self::API.'/tickets', ['subject' => 'x', 'category_id' => $cat])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $unused = TicketCategory::create(['name' => 'খালি', 'priority' => 'low']);
        $this->deleteJson(self::API."/ticket-categories/{$unused->id}")->assertOk();
    }

    public function test_staff_app_sees_only_own_tasks(): void
    {
        $karim = $this->customer('Karim', '01711111111');
        $tech = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('technician');
        $mine = $this->postJson(self::API.'/tickets', ['customer_id' => $karim->id, 'subject' => 'স্পিড কম', 'assigned_to' => $tech->id])->json('data.id');
        $other = $this->postJson(self::API.'/tickets', ['customer_id' => $karim->id, 'subject' => 'অন্য কাজ'])->json('data.id');
        $this->postJson(self::API."/tickets/{$mine}/comments", ['body' => 'অফিসের নোট', 'internal' => true])->assertCreated();

        $this->actingAs($tech, 'web');
        $this->getJson('/api/v1/staff/tickets')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine);
        $this->getJson("/api/v1/staff/tickets/{$other}")->assertNotFound();
        $this->getJson("/api/v1/staff/tickets/{$mine}")->assertOk()->assertJsonPath('data.customer.mobile', '01711111111')
            ->assertJsonPath('data.customer.address', 'ঢাকা');
        $this->postJson("/api/v1/staff/tickets/{$mine}/status", ['status' => 'closed'])->assertUnprocessable();
        $this->postJson("/api/v1/staff/tickets/{$mine}/status", ['status' => 'in_progress'])->assertOk();
        $this->post("/api/v1/staff/tickets/{$mine}/comments", ['body' => 'পৌঁছেছি', 'internal' => 0,
            'files' => [UploadedFile::fake()->image('site.jpg', 20, 20)]], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson("/api/v1/staff/tickets/{$mine}/status", ['status' => 'resolved', 'note' => 'কানেক্টর বদলানো'])->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->getJson('/api/v1/staff/tickets')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/staff/tickets?done=1')->assertOk()->assertJsonCount(1, 'data');
        $file = Ticket::find($mine)->attachments()->firstOrFail();
        $this->get("/api/v1/staff/ticket-files/{$file->id}")->assertOk();
        // Studio এর API স্টাফ ব্যবহার করতে পারে না
        $this->getJson(self::API.'/tickets')->assertForbidden();
    }

    public function test_reseller_tickets(): void
    {
        $user = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('reseller');
        $reseller = Reseller::create(['user_id' => $user->id, 'branch_id' => $this->branch->id, 'name' => 'Net Zone', 'mobile' => '01700000001',
            'commission_type' => 'percent', 'commission_value' => 10, 'credit_limit' => 0, 'status' => 'active']);
        $own = $this->customer('Rahim', '01722222222', $reseller);
        $direct = $this->customer('Karim', '01711111111');
        $officeTicket = $this->postJson(self::API.'/tickets', ['customer_id' => $direct->id, 'subject' => 'অফিসের কাস্টমার'])->json('data.id');

        $this->actingAs($user, 'web');
        $panel = '/api/v1/reseller';
        $this->getJson($panel.'/tickets/options')->assertOk()->assertJsonCount(7, 'data.categories');
        $this->postJson($panel.'/tickets', ['customer_id' => $direct->id, 'subject' => 'x'])->assertNotFound();
        $res = $this->post($panel.'/tickets', ['customer_id' => $own->id, 'category_id' => $this->category('স্পিড কম')->id,
            'files' => [UploadedFile::fake()->image('speed.png', 20, 20)], 'assigned_to' => $this->admin->id], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.source', 'reseller')->assertJsonPath('data.assignee', null);
        $id = $res->json('data.id');
        $this->assertSame($reseller->id, Ticket::find($id)->reseller_id);
        $this->getJson($panel.'/tickets')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($panel."/tickets/{$officeTicket}")->assertNotFound();

        // অফিসের নোট রিসেলার দেখে না
        $this->actingAs($this->admin, 'web');
        $this->post(self::API."/tickets/{$id}/comments", ['body' => 'গোপন নোট', 'internal' => 1, 'files' => [UploadedFile::fake()->image('x.png', 10, 10)]],
            ['Accept' => 'application/json'])->assertCreated();
        $this->postJson(self::API."/tickets/{$id}/comments", ['body' => 'টেকনিশিয়ান যাচ্ছে', 'internal' => 0])->assertCreated();
        $secret = Ticket::find($id)->attachments()->whereNotNull('comment_id')->firstOrFail();

        $this->actingAs($user, 'web');
        $timeline = collect($this->getJson($panel."/tickets/{$id}")->assertOk()->json('data.timeline'));
        $this->assertSame(['টেকনিশিয়ান যাচ্ছে'], $timeline->where('kind', 'comment')->pluck('body')->all());
        $this->get($panel."/ticket-files/{$secret->id}")->assertNotFound();
        $this->get($panel.'/ticket-files/'.$res->json('data.files.0.id'))->assertOk();
        $this->postJson($panel."/tickets/{$id}/comments", ['body' => 'কাস্টমার অপেক্ষা করছেন'])->assertCreated();
        $this->assertFalse(Ticket::find($id)->comments()->latest('id')->first()->is_internal);

        // সমাধানের পর আবার খোলা (কারণসহ)
        $this->actingAs($this->admin, 'web');
        $this->postJson(self::API."/tickets/{$id}/status", ['status' => 'resolved', 'note' => 'ঠিক হয়েছে'])->assertOk();
        $this->actingAs($user, 'web');
        $this->postJson($panel."/tickets/{$id}/reopen", [])->assertUnprocessable();
        $this->postJson($panel."/tickets/{$id}/reopen", ['note' => 'আবার স্লো'])->assertOk()->assertJsonPath('data.status', 'open');
    }

    public function test_ticket_report(): void
    {
        $karim = $this->customer('Karim', '01711111111');
        $tech = User::factory()->create(['branch_id' => $this->branch->id, 'name' => 'Tarek'])->assignRole('technician');
        $noNet = $this->category('ইন্টারনেট নেই')->id;
        $a = $this->postJson(self::API.'/tickets', ['customer_id' => $karim->id, 'category_id' => $noNet, 'assigned_to' => $tech->id])->json('data.id');
        $b = $this->postJson(self::API.'/tickets', ['customer_id' => $karim->id, 'category_id' => $noNet])->json('data.id');
        $this->postJson(self::API.'/tickets', ['subject' => 'এলাকায় সমস্যা', 'area_id' => $this->area->id, 'category_id' => $this->category('স্পিড কম')->id]);
        $this->travel(3)->hours();
        $this->postJson(self::API."/tickets/{$a}/status", ['status' => 'resolved', 'note' => 'ok'])->assertOk(); // ৩ ঘণ্টায়, সময়ের মধ্যে
        $this->postJson(self::API."/tickets/{$a}/rating", ['rating' => 5])->assertOk();
        $this->travel(5)->hours();
        $this->postJson(self::API."/tickets/{$b}/status", ['status' => 'resolved', 'note' => 'ok'])->assertOk(); // ৮ ঘণ্টায়, সময় পার

        $report = $this->getJson(self::API.'/reports/tickets?from=2026-12-01&to=2026-12-31')->assertOk()->json('data');
        $rows = collect($report['rows'])->keyBy('category');
        $this->assertEquals(['category' => 'ইন্টারনেট নেই', 'tickets' => 2, 'open_count' => 0, 'solved' => 2, 'met' => 1, 'late' => 1,
            'avg_hours' => 5.5, 'rated' => 1, 'avg_rating' => 5], $rows['ইন্টারনেট নেই']);
        $this->assertSame(1, $rows['স্পিড কম']['open_count']);
        $this->assertSame(['tickets' => 3, 'open_tickets' => 1, 'late' => 1], collect($report['summary'])->take(3)->pluck('value', 'key')->all());

        $byAssignee = collect($this->getJson(self::API.'/reports/tickets?group_by=assignee')->json('data.rows'))->pluck('tickets', 'assignee');
        $this->assertEquals(['কাউকে দেওয়া হয়নি' => 2, 'Tarek' => 1], $byAssignee->all());
        $detail = $this->getJson(self::API.'/reports/tickets?group_by=detail')->assertOk()->json('data');
        $this->assertCount(3, $detail['rows']);
        $this->assertSame(['TK000001', 'সেক্টর ১০', 'met', 3.0], [$detail['rows'][0]['number'], $detail['rows'][0]['area'], $detail['rows'][0]['sla'], (float) $detail['rows'][0]['hours']]);
        $this->assertSame('সেক্টর ১০', $detail['rows'][2]['area']); // কাস্টমার ছাড়া, এলাকার টিকেট
        $this->get(self::API.'/reports/tickets/export?group_by=detail')->assertOk();
    }
}
