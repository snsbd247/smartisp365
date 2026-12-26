<?php

namespace App\Modules\Hrm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Models\Payslip;
use App\Modules\Hrm\Services\AttendanceService;
use App\Modules\Hrm\Services\HrmView;
use App\Modules\Hrm\Services\LeaveService;
use App\Modules\Hrm\Services\PayrollService;
use App\Modules\Hrm\Support\HrmSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** নিজের হাজিরা, ছুটি, বেতন ও স্টেটমেন্ট (Studio প্রোফাইল ও স্টাফ অ্যাপ); কোনো অনুমতি লাগে না, শুধু নিজেরটা */
class MyHrController extends Controller
{
    use ApiResponse;

    public function __construct(private AttendanceService $attendance, private LeaveService $leaves, private PayrollService $payroll) {}

    public function show(Request $request): JsonResponse
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? today()->format('Y-m');
        $e = Employee::withoutGlobalScopes()->whereNull('deleted_at')->with(['branch', 'department', 'designation'])->where('user_id', $request->user()->id)->first();
        if (! $e) {
            return $this->ok(['employee' => null]);
        }
        $from = Carbon::parse("{$month}-01");
        $to = $from->copy()->endOfMonth();
        $sheet = $this->attendance->sheet(collect([$e]), $from, $to)[$e->id];
        $today = $this->attendance->row($e, today());
        $settings = HrmSettings::all();

        return $this->ok([
            'employee' => HrmView::employee($e, true),
            'today' => $today->exists ? HrmView::day($today) + ['status' => $today->status] : null,
            'rules' => ['gps' => $settings['gps_required'] || $settings['gps_radius'] > 0, 'start' => $settings['office_start'], 'end' => $settings['office_end']],
            'month' => $month,
            'days' => collect($sheet)->map(fn ($d, $date) => ['date' => $date, 'status' => $d['status'], 'attendance' => HrmView::day($d['row'])])->values(),
            'counts' => AttendanceService::count($sheet),
            'leave_balance' => array_values($this->leaves->balance($e, today()->year)),
            'leaves' => $e->leaves()->with(['type', 'decider'])->latest('id')->limit(20)->get()->map(fn ($l) => HrmView::leave($l)),
            'payslips' => Payslip::where('employee_id', $e->id)->with(['run', 'money', 'employee.designation', 'employee.branch'])->whereHas('run', fn ($q) => $q->whereIn('status', ['approved', 'paid']))->latest('id')->limit(24)->get()->map(fn ($p) => HrmView::payslip($p)),
            'balance' => $this->payroll->statement($e, today()->addDay()->toDateString(), today()->addDay()->toDateString())['closing'],
        ]);
    }

    public function statement(Request $request): JsonResponse
    {
        $d = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $e = $this->me($request);

        return $this->ok(['employee' => HrmView::employee($e), 'from' => $d['from'], 'to' => $d['to']] + $this->payroll->statement($e, $d['from'], $d['to']));
    }

    public function punch(Request $request): JsonResponse
    {
        $d = $request->validate(['lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'], 'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat']]);
        $e = $this->me($request);
        abort_unless($e->status === 'active', 409, 'আপনি এখন কর্মচারী তালিকায় চালু নেই');
        $row = $this->attendance->punch($e, isset($d['lat']) ? (float) $d['lat'] : null, isset($d['lng']) ? (float) $d['lng'] : null, $request->user());

        return $this->ok(HrmView::day($row), $row->check_out ? "বের হওয়ার সময় লেখা হয়েছে: {$row->check_out->format('h:i A')}" : "হাজিরা হয়েছে: {$row->check_in->format('h:i A')}");
    }

    public function leave(Request $request): JsonResponse
    {
        $this->leaves->request($this->me($request), $request->validate(LeaveController::rules()), $request->user());

        return $this->ok(null, 'ছুটির আবেদন গেছে', status: 201);
    }

    public function cancelLeave(Request $request, int $id): JsonResponse
    {
        $this->leaves->cancel(LeaveRequest::where('employee_id', $this->me($request)->id)->findOrFail($id), $request->user(), true);

        return $this->ok(null, 'আবেদন ফিরিয়ে নেওয়া হয়েছে');
    }

    private function me(Request $request): Employee
    {
        return Employee::withoutGlobalScopes()->whereNull('deleted_at')->where('user_id', $request->user()->id)->first() ?? abort(409, 'আপনার নাম এখনো কর্মচারী তালিকায় নেই; অফিসে জানান');
    }
}
