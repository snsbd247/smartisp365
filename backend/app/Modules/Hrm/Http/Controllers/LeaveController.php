<?php

namespace App\Modules\Hrm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\LeaveRequest;
use App\Modules\Hrm\Services\HrmView;
use App\Modules\Hrm\Services\LeaveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Studio → HRM → ছুটি */
class LeaveController extends Controller
{
    use ApiResponse;

    public function __construct(private LeaveService $leaves) {}

    public static function rules(): array
    {
        return ['leave_type_id' => ['required', 'integer'], 'from_date' => ['required', 'date_format:Y-m-d'], 'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'], 'reason' => ['nullable', 'string', 'max:500']];
    }

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.status' => ['nullable', 'in:pending,approved,rejected,cancelled'], 'filter.employee_id' => ['nullable', 'integer']])['filter'] ?? [];
        $page = LeaveRequest::with(['employee', 'type', 'decider'])->whereIn('employee_id', Employee::select('id'))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->when($f['employee_id'] ?? null, fn ($q, $v) => $q->where('employee_id', $v))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")->latest('from_date')->latest('id')->paginate($this->perPage($request));

        return $this->paged($page->through(fn ($l) => HrmView::leave($l)));
    }

    public function balance(Employee $employee): JsonResponse
    {
        return $this->ok(array_values($this->leaves->balance($employee, today()->year)));
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['employee_id' => ['required', 'integer']] + self::rules());
        $employee = Employee::findOrFail($d['employee_id']);
        $this->notOwn($request, $employee);
        $this->leaves->request($employee, $d, $request->user(), true);

        return $this->ok(null, 'ছুটি দেওয়া হয়েছে', status: 201);
    }

    public function decide(Request $request, int $id, string $action): JsonResponse
    {
        $leave = LeaveRequest::with('employee')->whereIn('employee_id', Employee::select('id'))->findOrFail($id);
        $this->notOwn($request, $leave->employee);
        $note = $request->validate(['reason' => [$action === 'reject' ? 'required' : 'nullable', 'string', 'max:500']], ['reason.required' => 'কারণ লিখুন'])['reason'] ?? null;
        match ($action) {
            'approve' => $this->leaves->approve($leave, $request->user(), $note),
            'reject' => $this->leaves->reject($leave, $request->user(), $note),
            'cancel' => $this->leaves->cancel($leave, $request->user(), false),
        };

        return $this->ok(null, ['approve' => 'ছুটি অনুমোদন হয়েছে', 'reject' => 'আবেদন ফেরত দেওয়া হয়েছে', 'cancel' => 'ছুটি বাতিল হয়েছে'][$action]);
    }

    /** নিজের ছুটি নিজে মঞ্জুর করা যায় না (মালিক ছাড়া) */
    private function notOwn(Request $request, Employee $employee): void
    {
        abort_if($employee->user_id === $request->user()->id && ! $request->user()->isSuperAdmin(), 403, 'নিজের ছুটি নিজে অনুমোদন করা যায় না');
    }
}
