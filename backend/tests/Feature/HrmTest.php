<?php

namespace Tests\Feature;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\JournalLine;
use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Accounts\Services\Journal;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Hrm\Models\Attendance;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\EmployeeAdvance;
use App\Modules\Hrm\Models\LeaveType;
use App\Modules\Hrm\Models\PayrollRun;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** ধাপ ১৩: কর্মচারী, হাজিরা (ফোন, মেশিনের ফাইল, হাতে), ছুটি, অগ্রিম, বেতন ও জার্নাল, নিজের পাতা, অনুমতি ও ব্রাঞ্চ */
class HrmTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio/hrm';

    private Branch $branch;

    private User $admin;

    private MoneyAccount $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-30 18:30:00')); // সোমবার; নভেম্বরে ৪টা শুক্রবার (৬, ১৩, ২০, ২৭)
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office', 'lat' => 23.8, 'lng' => 90.4]);
        $this->admin = $this->actingAsRole('admin');
        $this->cash = MoneyAccount::where('type', 'cash')->firstOrFail();
    }

    private function actingAsRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->as($user);

        return $user;
    }

    private function as(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function employee(array $extra = []): Employee
    {
        $id = $this->postJson(self::API.'/employees', $extra + ['name' => 'রহিম', 'branch_id' => $this->branch->id, 'join_date' => '2026-01-01', 'basic_salary' => 15000])->assertCreated()->json('data.id');

        return Employee::withoutGlobalScopes()->findOrFail($id);
    }

    private function bal(string $key): float
    {
        return app(Journal::class)->balance(Account::where('system_key', $key)->value('id'));
    }

    private function assertBalanced(): void
    {
        $this->assertSame(0.0, round((float) JournalLine::selectRaw('SUM(debit) - SUM(credit) AS d')->value('d'), 2));
    }

    public function test_employee_crud_encrypts_private_fields_and_hides_salary(): void
    {
        $user = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('technician');
        $e = $this->employee(['user_id' => $user->id, 'nid_number' => '1234567890', 'bank_account' => 'DBBL 111', 'device_user_id' => '7', 'mobile' => '01711000001',
            'salary_items' => [['name' => 'বাড়ি ভাড়া', 'type' => 'earning', 'calc' => 'percent', 'amount' => 40]]]);
        $this->assertSame(sprintf('EMP-%03d', $e->id), $e->code);
        $raw = DB::table('employees')->find($e->id);
        $this->assertStringNotContainsString('1234567890', $raw->nid_number);
        $this->assertStringNotContainsString('DBBL', $raw->bank_account);
        $log = AuditLog::where('auditable_type', Employee::class)->where('action', 'created')->firstOrFail();
        $this->assertSame('***', $log->new_values['nid_number']);
        $this->assertSame('***', $log->new_values['bank_account']);

        $this->getJson(self::API."/employees/{$e->id}")->assertOk()->assertJsonPath('data.bank_account', 'DBBL 111')->assertJsonPath('data.nid_number', '1234567890')->assertJsonPath('data.leave_balance.0.left', 10);
        $this->postJson(self::API.'/employees', ['name' => 'ক', 'join_date' => '2026-01-01', 'basic_salary' => 1, 'user_id' => $user->id, 'device_user_id' => '7'])->assertStatus(422)->assertJsonValidationErrors(['user_id', 'device_user_id']);

        // manager কর্মচারী দেখেন ও বদলান, বেতন দেখেন না, বদলাতেও পারেন না
        $this->actingAsRole('manager');
        $this->getJson(self::API."/employees/{$e->id}")->assertOk()->assertJsonMissingPath('data.basic_salary')->assertJsonMissingPath('data.payslips');
        $this->putJson(self::API."/employees/{$e->id}", ['name' => 'রহিম মিয়া', 'join_date' => '2026-01-01', 'branch_id' => $this->branch->id, 'user_id' => $user->id, 'basic_salary' => 99999])->assertOk();
        $this->assertSame([15000.0, 'রহিম মিয়া'], [$e->fresh()->basic_salary, $e->fresh()->name]);
        $this->getJson(self::API.'/payroll')->assertForbidden();
        $this->actingAsRole('support');
        $this->getJson(self::API.'/employees')->assertForbidden();

        $this->as($this->admin);
        $this->putJson(self::API."/employees/{$e->id}", ['name' => 'রহিম', 'join_date' => '2026-01-01', 'left_date' => '2026-11-20', 'basic_salary' => 15000])->assertOk();
        $this->assertSame('left', $e->fresh()->status);
        $this->deleteJson(self::API."/employees/{$e->id}")->assertOk();
        $this->getJson(self::API.'/employees')->assertJsonPath('meta.total', 0);
    }

    public function test_phone_punch_marks_late_checks_distance_and_second_punch_is_out(): void
    {
        $user = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('technician');
        $e = $this->employee(['user_id' => $user->id]);
        $this->as($user);
        $api = '/api/v1/staff/me/hr';
        $this->travelTo(Carbon::parse('2026-11-30 09:15:40'));
        $this->postJson("{$api}/punch")->assertStatus(422);
        Setting::put('hrm', 'gps_radius', 200);
        $this->postJson("{$api}/punch", ['lat' => 23.81, 'lng' => 90.4])->assertStatus(422);
        $this->postJson("{$api}/punch", ['lat' => 23.8005, 'lng' => 90.4])->assertOk()->assertJsonPath('data.in', '09:15');
        $this->assertSame('present', Attendance::firstOrFail()->status);
        $this->postJson("{$api}/punch", ['lat' => 23.8005, 'lng' => 90.4])->assertStatus(409);
        $this->travelTo(Carbon::parse('2026-11-30 18:05:00'));
        $this->postJson("{$api}/punch", ['lat' => 23.8, 'lng' => 90.4])->assertOk()->assertJsonPath('data.out', '18:05')->assertJsonPath('data.minutes', 529);
        $this->getJson("{$api}?month=2026-11")->assertOk()->assertJsonPath('data.employee.id', $e->id)->assertJsonPath('data.today.status', 'present')->assertJsonPath('data.counts.off', 4)->assertJsonPath('data.counts.absent', 25);

        $this->travelTo(Carbon::parse('2026-12-01 09:16:00'));
        $this->postJson("{$api}/punch", ['lat' => 23.8, 'lng' => 90.4])->assertOk();
        $this->assertSame('late', Attendance::whereDate('date', '2026-12-01')->firstOrFail()->status);

        $this->actingAsRole('technician'); // তালিকায় নেই
        $this->getJson($api)->assertOk()->assertJsonPath('data.employee', null);
        $this->postJson("{$api}/punch", ['lat' => 23.8, 'lng' => 90.4])->assertStatus(409);
    }

    public function test_machine_file_import_and_manual_correction(): void
    {
        $a = $this->employee(['device_user_id' => '7']);
        $b = $this->employee(['name' => 'করিম', 'device_user_id' => '12']);
        $file = "\t7\t2026-11-29 08:58:11\t1\t0\t1\t0\r\n\t7\t2026-11-29 13:00:00\t1\t0\t1\t0\r\n\t7\t2026-11-29 18:10:05\t1\t1\t1\t0\r\n0012,2026/11/29 9:40\r\n99\t2026-11-29 09:00:00\r\nNo,Time\r\n7\t2027-01-01 09:00:00\r\n";
        $this->post(self::API.'/attendance/import', ['file' => UploadedFile::fake()->createWithContent('1_attlog.dat', $file)], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.punches', 4)->assertJsonPath('data.days', 2)->assertJsonPath('data.unknown', ['99'])->assertJsonPath('data.skipped', 2);
        $day = $this->getJson(self::API.'/attendance?date=2026-11-29')->assertOk()->json('data');
        $this->assertSame(['present', '08:58', '18:10'], [$day['rows'][0]['day'], $day['rows'][0]['attendance']['in'], $day['rows'][0]['attendance']['out']]);
        $this->assertSame(['late', null], [$day['rows'][1]['day'], $day['rows'][1]['attendance']['out']]);

        // হাতে ঠিক করা দিন আবার ফাইল দিলেও বদলায় না
        $this->postJson(self::API.'/attendance', ['employee_id' => $b->id, 'date' => '2026-11-29', 'in' => '09:00', 'out' => '18:00', 'note' => 'মেশিন নষ্ট ছিল'])->assertOk();
        $this->post(self::API.'/attendance/import', ['file' => UploadedFile::fake()->createWithContent('a.csv', $file)], ['Accept' => 'application/json'])->assertOk();
        $row = Attendance::where('employee_id', $b->id)->firstOrFail();
        $this->assertSame(['present', 'manual', '09:00'], [$row->status, $row->source, $row->check_in->format('H:i')]);
        $this->postJson(self::API.'/attendance', ['employee_id' => $b->id, 'date' => '2026-12-05', 'in' => '09:00'])->assertStatus(422);
        $this->postJson(self::API.'/holidays', ['from' => '2026-11-10', 'to' => '2026-11-11', 'name' => 'ঈদ'])->assertCreated();
        $month = $this->getJson(self::API.'/attendance/month?month=2026-11')->assertOk()->json('data');
        $this->assertSame(['present' => 1, 'late' => 0, 'absent' => 22, 'leave' => 0, 'unpaid' => 0, 'off' => 4, 'holiday' => 2], $month['rows'][0]['counts']); // আজ (৩০) এখনো ফাঁকা
        $this->assertSame($a->id, $month['rows'][0]['id']);
    }

    public function test_leave_request_balance_approval_and_cancel(): void
    {
        $user = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('technician');
        $e = $this->employee(['user_id' => $user->id]);
        [$casual, , $unpaid] = LeaveType::orderBy('id')->pluck('id')->all();
        $this->as($user);
        $api = '/api/v1/staff/me/hr/leaves';
        $this->postJson($api, ['leave_type_id' => $casual, 'from_date' => '2026-12-01', 'to_date' => '2026-12-14'])->assertStatus(422)->assertJsonPath('message', 'এই ধরনের ছুটি বাকি 10 দিন, চাওয়া হয়েছে 12 দিন');
        $this->postJson($api, ['leave_type_id' => $casual, 'from_date' => '2026-12-04', 'to_date' => '2026-12-04'])->assertStatus(422); // শুক্রবার
        $this->postJson($api, ['leave_type_id' => $casual, 'from_date' => '2026-12-03', 'to_date' => '2026-12-05', 'reason' => 'বাড়ি যাব'])->assertCreated();
        $this->postJson($api, ['leave_type_id' => $casual, 'from_date' => '2026-12-05', 'to_date' => '2026-12-06'])->assertStatus(422);
        $leave = $e->leaves()->firstOrFail();
        $this->assertSame(2, $leave->days);
        $this->assertSame(1, $this->admin->fresh()->notifications()->count());

        $this->as($this->admin);
        $this->postJson(self::API."/leaves/{$leave->id}/reject")->assertStatus(422);
        $this->postJson(self::API."/leaves/{$leave->id}/approve")->assertOk();
        $this->postJson(self::API."/leaves/{$leave->id}/approve")->assertStatus(409);
        $this->assertSame(['2026-12-03', '2026-12-05'], Attendance::where('status', 'leave')->orderBy('date')->get()->map(fn ($r) => $r->date->toDateString())->all());
        $this->getJson(self::API."/employees/{$e->id}/leave-balance")->assertJsonPath('data.0.left', 8);
        $this->assertSame('leave_decided', $user->fresh()->notifications()->first()->data['kind']);
        $this->as($user);
        $this->deleteJson("{$api}/{$leave->id}")->assertStatus(409); // অনুমোদনের পর নিজে ফেরানো যায় না
        $this->as($this->admin);
        $this->postJson(self::API."/leaves/{$leave->id}/cancel")->assertOk();
        $this->assertSame(0, Attendance::count());

        // অফিস সরাসরি বিনা বেতনে ছুটি দিলে
        $this->postJson(self::API.'/leaves', ['employee_id' => $e->id, 'leave_type_id' => $unpaid, 'from_date' => '2026-11-02', 'to_date' => '2026-11-03'])->assertCreated();
        $this->assertSame(2, $this->getJson(self::API.'/attendance/month?month=2026-11')->json('data.rows.0.counts.unpaid'));

        // নিজের ছুটি নিজে অনুমোদন নয়
        $mine = $this->employee(['name' => 'এডমিন', 'user_id' => $this->admin->id]);
        $this->postJson(self::API.'/leaves', ['employee_id' => $mine->id, 'leave_type_id' => $casual, 'from_date' => '2026-12-07', 'to_date' => '2026-12-07'])->assertForbidden();
    }

    public function test_payroll_calculates_posts_pays_and_reverses(): void
    {
        $user = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('technician');
        $e = $this->employee(['user_id' => $user->id, 'collection_percent' => 2, 'connection_bonus' => 100, 'salary_items' => [
            ['name' => 'বাড়ি ভাড়া', 'type' => 'earning', 'calc' => 'percent', 'amount' => 20], ['name' => 'কল্যাণ তহবিল', 'type' => 'deduction', 'calc' => 'fixed', 'amount' => 200]]]);
        $half = $this->employee(['name' => 'নতুন', 'join_date' => '2026-11-16', 'basic_salary' => 10000]); // ১৫ দিন
        $c = Customer::create(['code' => 'C-1', 'name' => 'ক', 'mobile' => '01711000009', 'branch_id' => $this->branch->id, 'status' => 'active', 'address' => 'ঢাকা']);
        foreach ([['R1', 10000, 'verified', '2026-11-05'], ['R2', 5000, 'void', '2026-11-05'], ['R3', 7000, 'verified', '2026-10-31']] as [$no, $amount, $status, $date]) {
            Payment::create(['receipt_no' => $no, 'customer_id' => $c->id, 'amount' => $amount, 'method' => 'cash', 'collected_by' => $user->id, 'status' => $status, 'paid_at' => "{$date} 12:00:00"]);
        }
        $order = new WorkOrder(['type' => 'installation', 'status' => 'completed', 'assigned_to' => $user->id, 'completed_at' => '2026-11-08 12:00:00', 'branch_id' => $this->branch->id, 'customer_id' => $c->id, 'name' => 'ক', 'title' => 'ক']);
        $order->setRawAttributes(array_intersect_key($order->getAttributes(), array_flip(DB::getSchemaBuilder()->getColumnListing('work_orders'))));
        $order->save();
        $unpaid = LeaveType::where('is_paid', false)->value('id');
        $this->postJson(self::API.'/leaves', ['employee_id' => $e->id, 'leave_type_id' => $unpaid, 'from_date' => '2026-11-02', 'to_date' => '2026-11-02'])->assertCreated();
        $before = app(Journal::class)->balance($this->cash->account_id);
        $this->postJson(self::API.'/advances', ['employee_id' => $e->id, 'amount' => 3000, 'monthly' => 2000, 'money_account_id' => $this->cash->id, 'date' => '2026-11-10'])->assertCreated();
        $this->assertSame([3000.0, $before - 3000], [$this->bal('staff_advance'), app(Journal::class)->balance($this->cash->account_id)]);
        $this->postJson(self::API.'/adjustments', ['employee_id' => $e->id, 'month' => '2026-11', 'type' => 'bonus', 'amount' => 500, 'note' => 'ভালো কাজ'])->assertCreated();

        $id = $this->postJson(self::API.'/payroll', ['month' => '2026-11'])->assertCreated()->json('data.id');
        $run = $this->getJson(self::API."/payroll/{$id}")->assertOk()->json('data');
        // ১৫০০০ + ৩০০০ ভাড়া + ২% কালেকশন ২০০ + সংযোগ ১০০ + বোনাস ৫০০ = ১৮৮০০; কাটা: ১ দিন ৬০০ + ২০০; অগ্রিম ২০০০
        $slip = $run['payslips'][0];
        $this->assertEquals([18800, 300, 800, 2000, 16000], [$slip['gross'], $slip['commission'], $slip['deductions'], $slip['advance_recovery'], $slip['net']]);
        $this->assertEquals([5000, 15], [$run['payslips'][1]['net'], $run['payslips'][1]['breakdown']['days']['active']]);
        $this->assertSame(0.0, $this->bal('salary_payable')); // খসড়ায় হিসাবে ওঠে না
        $this->postJson(self::API.'/payroll', ['month' => '2026-11'])->assertCreated()->assertJsonPath('data.id', $id); // আবার হিসাব, একই তালিকা
        $run = $this->getJson(self::API."/payroll/{$id}")->json('data');
        $slip = $run['payslips'][0];
        $this->postJson(self::API.'/payroll', ['month' => '2026-12'])->assertStatus(422);

        $this->postJson(self::API."/payroll/{$id}/pay", ['money_account_id' => $this->cash->id, 'date' => '2026-11-30'])->assertStatus(409);
        $this->postJson(self::API."/payroll/{$id}/approve")->assertOk();
        $this->postJson(self::API."/payroll/{$id}/approve")->assertStatus(409);
        $this->assertSame([23000.0, -21000.0, 1000.0], [$this->bal('salary'), $this->bal('salary_payable'), $this->bal('staff_advance')]);
        $this->postJson(self::API.'/adjustments', ['employee_id' => $e->id, 'month' => '2026-11', 'type' => 'cut', 'amount' => 5, 'note' => 'দেরি'])->assertStatus(409);
        $this->postJson(self::API.'/advances/'.EmployeeAdvance::value('id').'/cancel')->assertStatus(409);

        $this->postJson(self::API."/payroll/{$id}/pay", ['money_account_id' => $this->cash->id, 'date' => '2026-11-30', 'ids' => [$slip['id']]])->assertOk();
        $this->assertSame([-5000.0, 'approved'], [$this->bal('salary_payable'), PayrollRun::find($id)->status]);
        $this->postJson(self::API."/payroll/{$id}/cancel")->assertStatus(409);
        $this->postJson(self::API."/payroll/{$id}/pay", ['money_account_id' => $this->cash->id, 'date' => '2026-11-30'])->assertOk();
        $this->assertSame([0.0, 'paid'], [$this->bal('salary_payable'), PayrollRun::find($id)->status]);
        $this->assertBalanced();

        // স্টেটমেন্ট: অগ্রিম ৩০০০, বেতন +১৮০০০, পেমেন্ট −১৬০০০ → −১০০০ (অগ্রিম বাকি)
        $st = $this->getJson(self::API."/employees/{$e->id}/statement?from=2026-11-01&to=2026-11-30")->assertOk()->json('data');
        $this->assertEquals([0, -1000, 3], [$st['opening'], $st['closing'], count($st['rows'])]);
        $this->as($user);
        $me = $this->getJson('/api/v1/staff/me/hr?month=2026-11')->assertOk()->json('data');
        $this->assertEquals([16000, -1000, 'paid'], [$me['payslips'][0]['net'], $me['balance'], $me['payslips'][0]['status']]);
        $this->getJson('/api/v1/staff/me/hr/statement?from=2026-11-01&to=2026-11-30')->assertOk()->assertJsonCount(3, 'data.rows');
        $this->getJson(self::API.'/payroll')->assertForbidden();

        // ভুল হলে পেছানো: পেমেন্ট বাতিল → তালিকা বাতিল → আবার নতুন তালিকা
        $this->as($this->admin);
        foreach ($run['payslips'] as $p) {
            $this->postJson(self::API."/payslips/{$p['id']}/unpay")->assertOk();
        }
        $this->postJson(self::API."/payslips/{$slip['id']}/unpay")->assertStatus(409);
        $this->postJson(self::API."/payroll/{$id}/pay", ['money_account_id' => $this->cash->id, 'date' => '2026-11-30', 'ids' => [$slip['id']]])->assertOk(); // আবার দিলে নতুন এন্ট্রি
        $this->assertSame(-5000.0, $this->bal('salary_payable'));
        $this->postJson(self::API."/payslips/{$slip['id']}/unpay")->assertOk();
        $this->postJson(self::API."/payroll/{$id}/cancel")->assertOk();
        $this->assertSame([0.0, 0.0, 3000.0, $before - 3000], [$this->bal('salary'), $this->bal('salary_payable'), $this->bal('staff_advance'), app(Journal::class)->balance($this->cash->account_id)]);
        $this->assertBalanced();
        $this->assertNotSame($id, $this->postJson(self::API.'/payroll', ['month' => '2026-11'])->assertCreated()->json('data.id'));
        $this->deleteJson(self::API."/employees/{$half->id}")->assertStatus(409);
    }

    public function test_absent_and_late_cut_only_when_turned_on_and_net_never_negative(): void
    {
        $e = $this->employee(['basic_salary' => 3000]);
        foreach (['2026-11-01', '2026-11-02', '2026-11-03', '2026-11-04'] as $date) {
            $this->postJson(self::API.'/attendance', ['employee_id' => $e->id, 'date' => $date, 'in' => '10:00'])->assertOk();
        }
        $net = function () {
            $id = $this->postJson(self::API.'/payroll', ['month' => '2026-11'])->assertCreated()->json('data.id');

            return $this->getJson(self::API."/payroll/{$id}")->json('data.payslips.0');
        };
        $this->assertEquals(3000, $net()['net']);
        Setting::put('hrm', 'late_days', 3);
        $this->assertEquals(2900, $net()['net']);
        Setting::put('hrm', 'deduct_absent', true);
        $this->assertEquals(3000 - 100 - 21 * 100, $net()['net']);
        $this->postJson(self::API.'/adjustments', ['employee_id' => $e->id, 'month' => '2026-11', 'type' => 'cut', 'amount' => 9000, 'note' => 'ক্ষতি'])->assertCreated();
        $slip = $net();
        $this->assertEquals([3000, 0], [$slip['deductions'], $slip['net']]);
        $id = PayrollRun::value('id');
        $this->postJson(self::API."/payroll/{$id}/approve")->assertOk();
        $this->assertSame('paid', PayrollRun::find($id)->status); // দেওয়ার কিছু নেই
        $this->assertBalanced();
    }

    public function test_branch_user_scope_setup_and_approval_permission(): void
    {
        $other = Branch::create(['code' => 'B2', 'name' => 'শাখা ২']);
        $this->employee();
        $b = $this->employee(['name' => 'শাখার লোক', 'branch_id' => $other->id]);
        $id = $this->postJson(self::API.'/payroll', ['month' => '2026-11'])->assertCreated()->json('data.id');

        $this->actingAsRole('admin', ['branch_id' => $other->id]);
        $this->getJson(self::API.'/employees')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $b->id);
        $this->getJson(self::API."/payroll/{$id}")->assertOk()->assertJsonCount(1, 'data.payslips')->assertJsonPath('data.totals.net', 15000);
        $this->postJson(self::API."/payroll/{$id}/approve")->assertForbidden();
        $this->getJson(self::API.'/employees/'.Employee::withoutGlobalScopes()->value('id'))->assertNotFound();

        $this->actingAsRole('accountant');
        $this->postJson(self::API."/payroll/{$id}/approve")->assertForbidden();
        $this->postJson(self::API.'/employees', ['name' => 'ক', 'join_date' => '2026-01-01', 'basic_salary' => 1])->assertForbidden();

        $this->as($this->admin);
        $setup = $this->getJson(self::API.'/options')->assertOk()->json('data');
        $body = ['departments' => ['টেকনিক্যাল', 'হিসাব'], 'designations' => ['লাইনম্যান'], 'settings' => ['office_start' => '10:00', 'weekly_off' => [5, 6]] + $setup['settings'],
            'leave_types' => array_map(fn ($t) => array_intersect_key($t, array_flip(['id', 'name', 'days_per_year', 'is_paid', 'is_active'])), $setup['leave_types'])];
        $this->putJson(self::API.'/setup', $body)->assertOk();
        $after = $this->getJson(self::API.'/options')->json('data');
        $this->assertSame(['10:00', [5, 6], 2, 3], [$after['settings']['office_start'], $after['settings']['weekly_off'], count($after['departments']), count($after['leave_types'])]);
        $b->update(['department_id' => $after['departments'][0]['id']]);
        $this->putJson(self::API.'/setup', ['departments' => []] + $body)->assertStatus(422);
    }
}
