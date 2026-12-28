<?php

namespace App\Modules\Demo\Services\Parts;

use App\Modules\Demo\Services\DemoWorld;
use App\Modules\Hrm\Models\Attendance;
use App\Modules\Hrm\Models\Department;
use App\Modules\Hrm\Models\Designation;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\Holiday;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\LeaveType;
use App\Modules\Hrm\Models\SalaryAdjustment;
use App\Modules\Hrm\Services\LeaveService;
use App\Modules\Hrm\Services\PayrollService;
use Carbon\Carbon;

/** কর্মচারী, হাজিরা, ছুটি, অগ্রিম ও মাসের বেতন */
final class Staff
{
    /** ইউজার => [নাম (ইউজার না থাকলে), বিভাগ, পদ, মূল বেতন, ব্রাঞ্চ] */
    private const PEOPLE = [
        'manager' => [null, 'অফিস', 'ম্যানেজার', 22000, 0], 'accountant' => [null, 'অফিস', 'হিসাবরক্ষক', 16000, 0], 'support' => [null, 'কাস্টমার কেয়ার', 'সাপোর্ট অফিসার', 12000, 0],
        'technician' => [null, 'টেকনিক্যাল', 'টেকনিশিয়ান', 13000, 0], 'technician2' => [null, 'টেকনিক্যাল', 'টেকনিশিয়ান', 12500, 1], 'technician3' => [null, 'টেকনিক্যাল', 'সহকারী টেকনিশিয়ান', 9500, 0],
        'collector' => [null, 'কালেকশন', 'বিল কালেক্টর', 9000, 0], 'collector2' => [null, 'কালেকশন', 'বিল কালেক্টর', 9000, 1], 'field' => [null, 'টেকনিক্যাল', 'লাইনম্যান', 10000, 0],
        'guard' => ['আব্দুস সালাম', 'অফিস', 'নৈশপ্রহরী', 8000, 0],
    ];

    /** @var array<string, Employee> */
    private array $staff = [];

    public function __construct(private DemoWorld $w, private LeaveService $leaves, private PayrollService $payroll) {}

    public function build(): void
    {
        $w = $this->w;
        $departments = $designations = [];
        $n = 0;
        foreach (self::PEOPLE as $key => [$name, $department, $designation, $basic, $b]) {
            $departments[$department] ??= Department::firstOrCreate(['name' => $department]);
            $designations[$designation] ??= Designation::firstOrCreate(['name' => $designation]);
            $user = $w->users[$key] ?? null;
            $this->staff[$key] = Employee::create(['code' => sprintf('DE%03d', ++$n), 'user_id' => $user?->id, 'branch_id' => $w->things["branch.{$b}"]->id, 'department_id' => $departments[$department]->id,
                'designation_id' => $designations[$designation]->id, 'name' => $name ?? $user->name, 'mobile' => $user?->mobile ?? $w->mobile(890), 'address' => 'সাভার, ঢাকা', 'join_date' => $w->start->copy()->subMonths(4 + $n)->day(1),
                'status' => 'active', 'basic_salary' => $basic, 'device_user_id' => (string) (100 + $n), 'collection_percent' => str_starts_with($key, 'collector') ? 1 : 0, 'connection_bonus' => str_starts_with($key, 'technician') ? 100 : 0,
                'salary_items' => [['name' => 'বাড়ি ভাড়া', 'type' => 'earning', 'calc' => 'percent', 'amount' => 30], ['name' => 'মোবাইল', 'type' => 'earning', 'calc' => 'fixed', 'amount' => 300]]]);
        }
        foreach (['02-21' => 'শহীদ দিবস ও আন্তর্জাতিক মাতৃভাষা দিবস', '03-26' => 'স্বাধীনতা দিবস', '05-01' => 'মে দিবস', '12-16' => 'বিজয় দিবস'] as $day => $name) {
            foreach (range($w->start->year, $w->now->year) as $year) {
                if (Carbon::parse("{$year}-{$day}")->betweenIncluded($w->start, $w->now) && ! Holiday::whereDate('date', "{$year}-{$day}")->exists()) {
                    Holiday::create(['date' => "{$year}-{$day}", 'name' => $name]);
                }
            }
        }
        $this->takeLeave('support', $w->start->copy()->addDays(18), 2, true);
        $this->takeLeave('technician', $w->start->copy()->addDays(47), 1, true);
        $this->takeLeave('collector', $w->start->copy()->addDays(66), 3, true);
        $this->takeLeave('accountant', $w->now->copy()->subDays(12), 1, true);
        $w->on($w->now->copy()->subHours(6), function () {
            $by = $this->w->as($this->w->users['technician3']);
            $from = now()->addDays(3);
            $from->dayOfWeek === 5 && $from->addDay();
            if ($from->year === now()->year) {
                $this->leaves->request($this->staff['technician3'], ['leave_type_id' => LeaveType::where('is_paid', true)->value('id'), 'from_date' => $from->toDateString(), 'to_date' => $from->toDateString(), 'reason' => 'গ্রামের বাড়ি যেতে হবে'], $by);
            }
        });
        $w->daily('21:30', fn ($at) => $this->attendance($at));
        $w->now->format('H:i') < '21:30' && $w->on($w->now, fn ($at) => $this->attendance($at)); // আজ: যারা এসে গেছে
        $w->on($w->start->copy()->addDays(33)->setTime(14, 0), fn () => $this->payroll->advance($this->staff['technician2'], ['date' => today()->toDateString(), 'amount' => 6000, 'monthly' => 2000, 'note' => 'চিকিৎসার জন্য'], $this->w->money('cash'), $this->w->admin));
        $w->monthly(2, '12:00', fn () => $this->pay());
    }

    private function takeLeave(string $who, Carbon $from, int $days, bool $approved): void
    {
        $holiday = fn () => Holiday::whereBetween('date', [$from->toDateString(), $from->copy()->addDays($days - 1)->toDateString().' 23:59:59'])->exists();
        while ($from->dayOfWeek >= 5 || $from->dayOfWeek + $days > 5 || $holiday()) { // শুক্রবার ও সরকারি ছুটি বাদে টানা দিন
            $from->addDay();
        }
        $to = $from->copy()->addDays($days - 1);
        if ($from->year === $to->year) {
            $this->w->on($from->copy()->subDays(2)->setTime(10, 20), fn () => $this->leaves->request($this->staff[$who], ['leave_type_id' => LeaveType::where('is_paid', true)->orderBy('id')->value('id'), 'from_date' => $from->toDateString(), 'to_date' => $to->toDateString(),
                'reason' => 'পারিবারিক কাজ'], $this->w->admin, $approved));
        }
    }

    private function attendance(Carbon $at): void
    {
        $day = $at->toDateString();
        if ($at->dayOfWeek === 5 || Holiday::whereDate('date', $day)->exists()) {
            return;
        }
        $rows = [];
        $over = $at->format('H:i') >= '21:30';
        foreach ($this->staff as $key => $e) {
            if (Attendance::where('employee_id', $e->id)->whereDate('date', $day)->exists() || LeaveRequest::where('employee_id', $e->id)->where('status', 'approved')->whereDate('from_date', '<=', $day)->whereDate('to_date', '>=', $day)->exists()) {
                continue;
            }
            $late = $this->w->chance(11);
            $absent = $this->w->chance(3);
            $in = $at->copy()->setTime(9, 0)->addMinutes($late ? mt_rand(20, 70) : mt_rand(-20, 12));
            if (! $over && ($absent || $in->gt($at))) {
                continue;
            }
            $gps = str_starts_with($key, 'technician') || str_starts_with($key, 'collector');
            $b = $this->w->things['branch.'.self::PEOPLE[$key][4]];
            $rows[] = ['employee_id' => $e->id, 'date' => $day, 'check_in' => $absent ? null : $in, 'check_out' => $absent || ! $over ? null : $at->copy()->setTime(18, 0)->addMinutes(mt_rand(0, 80)), 'status' => $absent ? 'absent' : ($late ? 'late' : 'present'),
                'source' => $absent ? 'manual' : ($gps ? 'gps' : 'device'), 'lat' => $gps && ! $absent ? $b->lat + mt_rand(-20, 20) / 100000 : null, 'lng' => $gps && ! $absent ? $b->lng + mt_rand(-20, 20) / 100000 : null,
                'distance' => $gps && ! $absent ? mt_rand(3, 35) : null, 'created_at' => $in, 'updated_at' => $at];
        }
        Attendance::insert($rows);
    }

    private function pay(): void
    {
        $month = today()->startOfMonth()->subDay();
        if ($month->lt($this->w->start)) {
            return;
        }
        SalaryAdjustment::create(['employee_id' => $this->staff['technician']->id, 'month' => $month->format('Y-m'), 'type' => 'bonus', 'amount' => 500, 'note' => 'বেশি লাইন বসানো', 'created_by' => $this->w->admin->id]);
        $run = $this->payroll->build($month->format('Y-m'), $this->w->admin);
        $this->payroll->approve($run, $this->w->admin);
        // শেষ মাসের দুজনের বেতন এখনো বাকি
        $last = $month->copy()->addMonth()->isSameMonth($this->w->now);
        $ids = $run->payslips()->orderBy('id')->pluck('id');
        $this->payroll->pay($run->fresh(), $last ? $ids->slice(0, -2)->values()->all() : null, $this->w->money('bank'), today()->toDateString(), $this->w->admin);
    }
}
