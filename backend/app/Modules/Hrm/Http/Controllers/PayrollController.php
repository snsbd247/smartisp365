<?php

namespace App\Modules\Hrm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Services\MoneyRouter;
use App\Modules\Accounts\Support\AccountSettings;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\EmployeeAdvance;
use App\Modules\Hrm\Models\PayrollRun;
use App\Modules\Hrm\Models\Payslip;
use App\Modules\Hrm\Models\SalaryAdjustment;
use App\Modules\Hrm\Services\HrmView;
use App\Modules\Hrm\Services\PayrollService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Studio → HRM → বেতন (`payroll.view` / `payroll.manage` = খসড়া, বোনাস, অগ্রিম / `payroll.approve` = অনুমোদন ও টাকা দেওয়া) */
class PayrollController extends Controller
{
    use ApiResponse;

    public function __construct(private PayrollService $payroll) {}

    public function index(Request $request): JsonResponse
    {
        $own = $this->own($request);

        return $this->paged(PayrollRun::with('approver')->withCount(['payslips' => $own])->withSum(['payslips' => $own], 'net')->withSum(['payslips as due' => fn ($q) => $own($q)->where('status', 'due')], 'net')
            ->orderByDesc('month')->orderByDesc('id')->paginate($this->perPage($request))
            ->through(fn (PayrollRun $r) => $this->run($r) + ['employees' => $r->payslips_count, 'net' => round((float) $r->payslips_sum_net, 2), 'due' => $r->status === 'cancelled' ? 0 : round((float) $r->due, 2)]));
    }

    public function show(Request $request, PayrollRun $run): JsonResponse
    {
        $slips = $this->own($request)($run->payslips()->with(['employee.designation', 'employee.branch', 'money']))->orderBy('employee_id')->get()->each->setRelation('run', $run);

        return $this->ok($this->run($run->load('approver')) + ['payslips' => $slips->map(fn ($p) => HrmView::payslip($p)),
            'totals' => collect(['gross', 'commission', 'deductions', 'advance_recovery', 'net'])->mapWithKeys(fn ($k) => [$k => round($slips->sum($k), 2)])]);
    }

    public function build(Request $request): JsonResponse
    {
        $this->headOffice($request);
        $month = $request->validate(['month' => ['required', 'date_format:Y-m', 'before_or_equal:'.today()->format('Y-m')]], ['month.before_or_equal' => 'আগামী মাসের বেতন এখন করা যায় না'])['month'];

        return $this->ok(['id' => $this->payroll->build($month, $request->user())->id], 'বেতনের খসড়া তৈরি হয়েছে', status: 201);
    }

    public function approve(Request $request, PayrollRun $run): JsonResponse
    {
        $this->headOffice($request);
        $this->payroll->approve($run, $request->user());

        return $this->ok(null, 'বেতন অনুমোদন হয়েছে, এখন টাকা দিতে পারেন');
    }

    public function cancel(Request $request, PayrollRun $run): JsonResponse
    {
        $this->headOffice($request);
        abort_unless($run->status === 'draft' || $request->user()->can('payroll.approve'), 403);
        $this->payroll->cancel($run, $request->user());

        return $this->ok(null, 'বেতনের তালিকা বাতিল হয়েছে');
    }

    public function pay(Request $request, PayrollRun $run): JsonResponse
    {
        $this->headOffice($request);
        $d = $request->validate(['money_account_id' => ['required', 'integer'], 'date' => $this->dateRules(), 'ids' => ['nullable', 'array'], 'ids.*' => ['integer']], $this->dateMessages());
        $n = $this->payroll->pay($run, $d['ids'] ?? null, MoneyRouter::check($d['money_account_id'], $request->user()), $d['date'], $request->user());

        return $this->ok(null, "{$n} জনের বেতন দেওয়া হয়েছে");
    }

    public function unpay(Request $request, Payslip $payslip): JsonResponse
    {
        $this->headOffice($request);
        $this->payroll->unpay($payslip, $request->user());

        return $this->ok(null, 'বেতন দেওয়া বাতিল হয়েছে');
    }

    // ── বোনাস ও জরিমানা ──

    public function adjustments(Request $request): JsonResponse
    {
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];

        return $this->ok(SalaryAdjustment::with('employee')->where('month', $month)->whereIn('employee_id', Employee::select('id'))->latest('id')->get()
            ->map(fn ($a) => $a->only(['id', 'employee_id', 'month', 'type', 'amount', 'note']) + ['employee' => $a->employee?->name]));
    }

    public function storeAdjustment(Request $request): JsonResponse
    {
        $d = $request->validate(['employee_id' => ['required', 'integer'], 'month' => ['required', 'date_format:Y-m'], 'type' => ['required', 'in:bonus,cut'], 'amount' => ['required', 'numeric', 'between:1,99999999'], 'note' => ['required', 'string', 'max:255']]);
        Employee::findOrFail($d['employee_id']);
        $this->openMonth($d['month']);
        SalaryAdjustment::create($d + ['created_by' => $request->user()->id]);

        return $this->ok(null, 'যোগ হয়েছে; খসড়া আগে বানানো থাকলে নতুন করে হিসাব করুন', status: 201);
    }

    public function destroyAdjustment(SalaryAdjustment $adjustment): JsonResponse
    {
        Employee::findOrFail($adjustment->employee_id);
        $this->openMonth($adjustment->month);
        $adjustment->delete();

        return $this->ok(null, 'মুছে ফেলা হয়েছে');
    }

    // ── অগ্রিম ──

    public function advances(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.status' => ['nullable', 'in:open,closed,cancelled'], 'filter.employee_id' => ['nullable', 'integer']])['filter'] ?? [];

        return $this->paged(EmployeeAdvance::with(['employee', 'money'])->whereIn('employee_id', Employee::select('id'))->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['employee_id'] ?? null, fn ($q, $v) => $q->where('employee_id', $v))->latest('date')->latest('id')->paginate($this->perPage($request))->through(fn ($a) => HrmView::advance($a)));
    }

    public function storeAdvance(Request $request): JsonResponse
    {
        $d = $request->validate(['employee_id' => ['required', 'integer'], 'amount' => ['required', 'numeric', 'between:1,99999999'], 'monthly' => ['nullable', 'numeric', 'min:1', 'lte:amount'],
            'money_account_id' => ['required', 'integer'], 'date' => $this->dateRules(), 'note' => ['nullable', 'string', 'max:255']], $this->dateMessages() + ['monthly.lte' => 'অগ্রিমের চেয়ে বেশি কাটা যায় না']);
        $employee = Employee::findOrFail($d['employee_id']);
        abort_if($employee->user_id === $request->user()->id && ! $request->user()->isSuperAdmin(), 403, 'নিজের অগ্রিম নিজে লেখা যায় না');
        $this->payroll->advance($employee, $d, MoneyRouter::check($d['money_account_id'], $request->user()), $request->user());

        return $this->ok(null, 'অগ্রিম দেওয়া হয়েছে', status: 201);
    }

    /** মাসে কত কাটবে তা পরে বদলানো যায় */
    public function updateAdvance(Request $request, int $id): JsonResponse
    {
        $advance = $this->findAdvance($id);
        abort_unless($advance->status === 'open', 409, 'এই অগ্রিম চালু নেই');
        $advance->update($request->validate(['monthly' => ['required', 'numeric', 'min:0', 'max:'.$advance->amount]]));

        return $this->ok(null, 'সংরক্ষণ হয়েছে');
    }

    public function cancelAdvance(Request $request, int $id): JsonResponse
    {
        $this->payroll->cancelAdvance($this->findAdvance($id), $request->user());

        return $this->ok(null, 'অগ্রিম বাতিল হয়েছে');
    }

    // ────

    private function findAdvance(int $id): EmployeeAdvance
    {
        return EmployeeAdvance::whereIn('employee_id', Employee::select('id'))->findOrFail($id);
    }

    private function run(PayrollRun $r): array
    {
        return $r->only(['id', 'month', 'status']) + ['approved_by' => $r->approver?->name, 'approved_at' => $r->approved_at?->toIso8601String(), 'updated_at' => $r->updated_at->toIso8601String()];
    }

    /** ব্রাঞ্চের ইউজার শুধু নিজের ব্রাঞ্চের বেতন দেখে */
    private function own(Request $request): \Closure
    {
        $branch = $request->user()->branch_id;

        return fn ($q) => $q->when($branch, fn ($q) => $q->where('branch_id', $branch));
    }

    private function headOffice(Request $request): void
    {
        abort_if($request->user()->branch_id !== null, 403, 'সব ব্রাঞ্চের বেতন একসাথে হয়, তাই এটা হেড অফিসের ইউজার করবেন');
    }

    private function openMonth(string $month): void
    {
        abort_if(PayrollRun::where('month', $month)->whereIn('status', ['approved', 'paid'])->exists(), 409, 'এই মাসের বেতন অনুমোদন হয়ে গেছে');
    }

    private function dateRules(): array
    {
        return ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...(($locked = AccountSettings::get('locked_until')) ? ["after:{$locked}"] : [])];
    }

    private function dateMessages(): array
    {
        return ['date.after' => 'এই তারিখ পর্যন্ত হিসাব বন্ধ করা আছে', 'date.before_or_equal' => 'আগামী তারিখ দেওয়া যায় না'];
    }
}
