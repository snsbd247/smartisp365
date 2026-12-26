<?php

namespace App\Modules\Hrm\Services;

use App\Modules\Hrm\Models\Attendance;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\EmployeeAdvance;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\Payslip;

/** API তে যা দেখানো হয় */
final class HrmView
{
    public static function employee(Employee $e, bool $salary = false, bool $full = false): array
    {
        return $e->only(['id', 'code', 'name', 'mobile', 'status', 'branch_id', 'department_id', 'designation_id', 'user_id'])
            + ['branch' => $e->branch?->name, 'department' => $e->department?->name, 'designation' => $e->designation?->name, 'user' => $e->user?->name, 'photo' => $e->photo,
                'join_date' => $e->join_date->toDateString(), 'left_date' => $e->left_date?->toDateString()]
            + ($full ? $e->only(['nid_number', 'address', 'emergency_contact', 'device_user_id', 'note']) : [])
            + ($salary ? $e->only($full ? Employee::SALARY_FIELDS : ['basic_salary']) : []);
    }

    public static function day(?Attendance $a): ?array
    {
        return $a ? $a->only(['id', 'source', 'note', 'lat', 'lng', 'distance', 'out_lat', 'out_lng']) + ['in' => $a->check_in?->format('H:i'), 'out' => $a->check_out?->format('H:i'),
            'minutes' => $a->check_in && $a->check_out ? (int) $a->check_in->diffInMinutes($a->check_out) : null] : null;
    }

    public static function leave(LeaveRequest $l): array
    {
        return $l->only(['id', 'employee_id', 'days', 'reason', 'status', 'decision_note']) + ['employee' => $l->employee?->name, 'code' => $l->employee?->code, 'type' => $l->type?->name, 'is_paid' => $l->type?->is_paid,
            'from_date' => $l->from_date->toDateString(), 'to_date' => $l->to_date->toDateString(), 'decided_by' => $l->decider?->name, 'created_at' => $l->created_at->toIso8601String()];
    }

    public static function payslip(Payslip $p): array
    {
        return $p->only(['id', 'employee_id', 'gross', 'commission', 'deductions', 'advance_recovery', 'net', 'breakdown', 'status'])
            + ['employee' => $p->employee?->name, 'code' => $p->employee?->code, 'designation' => $p->employee?->designation?->name, 'branch' => $p->employee?->branch?->name,
                'month' => $p->run?->month, 'run_status' => $p->run?->status, 'paid_on' => $p->paid_on?->toDateString(), 'account' => $p->money?->name, 'cancellable' => $p->status === 'paid' && $p->pay_no > 0];
    }

    public static function advance(EmployeeAdvance $a): array
    {
        return $a->only(['id', 'employee_id', 'amount', 'monthly', 'recovered', 'status', 'note']) + ['left' => $a->status === 'cancelled' ? 0 : $a->left(), 'date' => $a->date->toDateString(),
            'employee' => $a->employee?->name, 'code' => $a->employee?->code, 'account' => $a->money?->name];
    }
}
