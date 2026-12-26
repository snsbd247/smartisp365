<?php

namespace App\Modules\Hrm\Services;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Panel;
use App\Modules\Hrm\Models\Attendance;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\LeaveType;
use App\Modules\Notification\Services\Notify;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** ছুটির আবেদন ও অনুমোদন; দিন গোনায় সাপ্তাহিক ও সরকারি ছুটি বাদ */
class LeaveService
{
    public function __construct(private AttendanceService $attendance) {}

    /** $approved = অফিস থেকে সরাসরি দিলে */
    public function request(Employee $employee, array $data, User $by, bool $approved = false): LeaveRequest
    {
        return DB::transaction(function () use ($employee, $data, $by, $approved) {
            Employee::withoutGlobalScopes()->lockForUpdate()->findOrFail($employee->id);
            [$from, $to] = [Carbon::parse($data['from_date']), Carbon::parse($data['to_date'])];
            $type = LeaveType::where('is_active', true)->find($data['leave_type_id']) ?? throw ValidationException::withMessages(['leave_type_id' => 'ছুটির ধরন বাছুন']);
            if ($from->lt($employee->join_date) || ($employee->left_date && $to->gt($employee->left_date))) {
                throw ValidationException::withMessages(['from_date' => 'এই তারিখে তিনি চাকরিতে নেই']);
            }
            if ($employee->leaves()->whereIn('status', ['pending', 'approved'])->where('from_date', '<=', $to->toDateString().' 23:59:59')->where('to_date', '>=', $from->toDateString())->exists()) {
                throw ValidationException::withMessages(['from_date' => 'এই সময়ে আগেই ছুটির আবেদন আছে']);
            }
            if ($from->year !== $to->year) {
                throw ValidationException::withMessages(['to_date' => 'দুই বছরে পড়লে আলাদা দুটো আবেদন করুন']);
            }
            $days = count($this->attendance->workingDays($from, $to));
            if (! $days) {
                throw ValidationException::withMessages(['to_date' => 'এই দিনগুলো এমনিতেই ছুটি']);
            }
            $left = $this->balance($employee, $from->year)[$type->id]['left'] ?? null;
            if ($left !== null && $days > $left) {
                throw ValidationException::withMessages(['leave_type_id' => "এই ধরনের ছুটি বাকি {$left} দিন, চাওয়া হয়েছে {$days} দিন"]);
            }
            $leave = $employee->leaves()->create(['leave_type_id' => $type->id, 'from_date' => $from->toDateString(), 'to_date' => $to->toDateString(), 'days' => $days,
                'reason' => $data['reason'] ?? null, 'status' => 'pending', 'created_by' => $by->id]);
            if ($approved) {
                return $this->approve($leave, $by, null);
            }
            Notify::users($this->approvers($employee), 'leave_requested', "{$employee->name}: {$days} দিনের ছুটি চান", $leave->reason, '/studio/hrm/leave');

            return $leave;
        });
    }

    public function approve(LeaveRequest $leave, User $by, ?string $note): LeaveRequest
    {
        return DB::transaction(function () use ($leave, $by, $note) {
            $leave = $this->lock($leave, ['pending']);
            foreach ($this->attendance->workingDays($leave->from_date, $leave->to_date) as $date) {
                $row = $this->attendance->row($leave->employee, Carbon::parse($date));
                if (! $row->check_in) {
                    $row->fill(['status' => 'leave', 'source' => 'leave', 'leave_request_id' => $leave->id, 'updated_by' => $by->id])->save();
                }
            }

            return $this->decide($leave, 'approved', $by, $note);
        });
    }

    public function reject(LeaveRequest $leave, User $by, string $reason): LeaveRequest
    {
        return DB::transaction(fn () => $this->decide($this->lock($leave, ['pending']), 'rejected', $by, $reason));
    }

    /** অনুমোদনের পরও বাতিল করা যায় (কাজে চলে এলে) */
    public function cancel(LeaveRequest $leave, User $by, bool $self): LeaveRequest
    {
        return DB::transaction(function () use ($leave, $by, $self) {
            $leave = $this->lock($leave, $self ? ['pending'] : ['pending', 'approved']);
            Attendance::where('leave_request_id', $leave->id)->where('status', 'leave')->delete();

            return $this->decide($leave, 'cancelled', $by, null);
        });
    }

    /** @return array<int, array{id: int, name: string, is_paid: bool, total: int, used: int, left: ?int}> left null = সীমা নেই */
    public function balance(Employee $employee, int $year): array
    {
        $used = $employee->leaves()->whereIn('status', ['pending', 'approved'])->whereYear('from_date', $year)->groupBy('leave_type_id')->selectRaw('leave_type_id, SUM(days) AS d')->pluck('d', 'leave_type_id');

        return LeaveType::where('is_active', true)->orderBy('id')->get()->mapWithKeys(fn (LeaveType $t) => [$t->id => ['id' => $t->id, 'name' => $t->name, 'is_paid' => $t->is_paid,
            'total' => $t->days_per_year, 'used' => (int) ($used[$t->id] ?? 0), 'left' => $t->days_per_year ? max(0, $t->days_per_year - (int) ($used[$t->id] ?? 0)) : null]])->all();
    }

    private function decide(LeaveRequest $leave, string $status, User $by, ?string $note): LeaveRequest
    {
        $leave->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
        $user = $leave->employee->user;
        $text = ['approved' => 'অনুমোদন হয়েছে', 'rejected' => 'অনুমোদন হয়নি', 'cancelled' => 'বাতিল হয়েছে'][$status];
        Notify::user($user, 'leave_decided', "আপনার ছুটি {$text} ({$leave->from_date->format('d-m-Y')} থেকে {$leave->days} দিন)", $note, $user?->panel() === Panel::STAFF ? '/staff/hr' : '/studio/profile');

        return $leave;
    }

    private function lock(LeaveRequest $leave, array $statuses): LeaveRequest
    {
        $leave = LeaveRequest::with('employee.user')->lockForUpdate()->findOrFail($leave->id);
        if (! in_array($leave->status, $statuses, true)) {
            throw new ConflictHttpException('এই আবেদনে আগেই সিদ্ধান্ত হয়েছে');
        }

        return $leave;
    }

    private function approvers(Employee $employee)
    {
        return User::query()->where(fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', 'super_admin'))
            ->orWhereHas('roles.permissions', fn ($p) => $p->where('name', 'hrm.manage'))->orWhereHas('permissions', fn ($p) => $p->where('name', 'hrm.manage')))
            ->get()->filter(fn (User $u) => $u->seesBranch($employee->branch_id));
    }
}
