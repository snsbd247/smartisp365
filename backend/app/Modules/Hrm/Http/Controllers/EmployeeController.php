<?php

namespace App\Modules\Hrm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\Trash;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Panel;
use App\Modules\Hrm\Models\Department;
use App\Modules\Hrm\Models\Designation;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\LeaveType;
use App\Modules\Hrm\Models\Payslip;
use App\Modules\Hrm\Services\HrmView;
use App\Modules\Hrm\Services\LeaveService;
use App\Modules\Hrm\Services\PayrollService;
use App\Modules\Hrm\Support\HrmSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Studio → HRM → কর্মচারী, বিভাগ/পদ, ছুটির ধরন ও নিয়ম (`hrm.view` / `hrm.manage`; বেতনের ঘরে `payroll.*`) */
class EmployeeController extends Controller
{
    use ApiResponse;

    public function options(Request $request): JsonResponse
    {
        $by = $request->user();
        $mine = fn ($q) => $q->when($by->branch_id, fn ($q, $b) => $q->where('branch_id', $b));

        return $this->ok([
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'designations' => Designation::orderBy('name')->get(['id', 'name']),
            'branches' => Branch::when($by->branch_id, fn ($q, $b) => $q->where('id', $b))->orderBy('name')->get(['id', 'name']),
            'employees' => Employee::orderBy('name')->get()->map(fn ($e) => $e->only(['id', 'code', 'name', 'status'])),
            'users' => $mine(User::with('roles'))->orderBy('name')->get()->filter(fn (User $u) => in_array($u->panel(), [Panel::STUDIO, Panel::STAFF], true))->values()
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'mobile' => $u->mobile, 'taken' => Employee::withoutGlobalScopes()->where('user_id', $u->id)->exists()]),
            'leave_types' => LeaveType::orderBy('id')->get(),
            'settings' => HrmSettings::all(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.search' => ['nullable', 'string', 'max:100'], 'filter.status' => ['nullable', 'in:active,left'], 'filter.department_id' => ['nullable', 'integer'],
            'filter.branch_id' => ['nullable', 'integer']])['filter'] ?? [];
        $page = Employee::with(['branch', 'department', 'designation', 'user'])
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', $like = '%'.addcslashes($s, '%_\\').'%')->orWhere('code', 'like', $like)->orWhere('mobile', 'like', $like)))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->when($f['department_id'] ?? null, fn ($q, $v) => $q->where('department_id', $v))
            ->when($f['branch_id'] ?? null, fn ($q, $v) => $q->where('branch_id', $v))
            ->orderBy('status')->orderBy('id')->paginate($this->perPage($request));
        $salary = $request->user()->can('payroll.view');

        return $this->paged($page->through(fn (Employee $e) => HrmView::employee($e, $salary)));
    }

    public function show(Request $request, Employee $employee, LeaveService $leaves): JsonResponse
    {
        $salary = $request->user()->can('payroll.view');

        return $this->ok(HrmView::employee($employee, $salary, true) + ['leave_balance' => array_values($leaves->balance($employee, today()->year))]
            + ($salary ? ['advances' => $employee->advances()->with('money')->latest('id')->limit(20)->get()->map(fn ($a) => HrmView::advance($a)),
                'payslips' => $employee->hasMany(Payslip::class)->with(['run', 'money', 'employee.designation', 'employee.branch'])->whereHas('run', fn ($q) => $q->whereIn('status', ['approved', 'paid']))->latest('id')->limit(24)->get()->map(fn ($p) => HrmView::payslip($p))] : []));
    }

    public function store(Request $request): JsonResponse
    {
        $employee = DB::transaction(function () use ($request) {
            $employee = Employee::create($this->validated($request) + ['status' => 'active']);
            if (! $employee->code) {
                $n = $employee->id;
                while (Employee::withoutGlobalScopes()->where('code', $code = sprintf('EMP-%03d', $n))->exists()) {
                    $n++;
                }
                $employee->forceFill(['code' => $code])->saveQuietly();
            }

            return $employee;
        });

        return $this->ok(['id' => $employee->id], 'কর্মচারী যোগ হয়েছে', status: 201);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        $employee->update($this->validated($request, $employee));

        return $this->ok(null, 'সংরক্ষণ হয়েছে');
    }

    public function destroy(Employee $employee): JsonResponse
    {
        abort_if(Payslip::where('employee_id', $employee->id)->exists() || $employee->advances()->exists(), 409, 'বেতন বা অগ্রিমের হিসাব আছে, মোছা যায় না; চাকরি ছাড়ার তারিখ বসান');
        DB::transaction(function () use ($employee) {
            Trash::put($employee);
            $employee->forceFill(['user_id' => null, 'code' => null, 'device_user_id' => null])->saveQuietly();
            $employee->delete();
        });

        return $this->ok(null, 'মুছে ফেলা হয়েছে');
    }

    /** আইডি কার্ড ও তালিকার ছবি; পাবলিক ফোল্ডারে নয়, লগিন করা HRM ইউজারই দেখে */
    public function photo(Employee $employee): StreamedResponse
    {
        abort_unless($employee->photo && Storage::disk('local')->exists("hrm/photos/{$employee->photo}"), 404);

        return Storage::disk('local')->response("hrm/photos/{$employee->photo}", null, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function storePhoto(Request $request, Employee $employee): JsonResponse
    {
        $file = $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072']])['photo'];
        $old = $employee->photo;
        $name = Str::random(32).'.'.$file->extension(); // প্রতিবার নতুন নাম, তাই ব্রাউজারে পুরোনো ছবি আটকে থাকে না
        $file->storeAs('hrm/photos', $name, 'local');
        $employee->update(['photo' => $name]);
        $this->dropPhoto($old);

        return $this->ok(['photo' => $name], 'ছবি সংরক্ষণ হয়েছে');
    }

    public function destroyPhoto(Employee $employee): JsonResponse
    {
        $old = $employee->photo;
        $employee->update(['photo' => null]);
        $this->dropPhoto($old);

        return $this->ok(null, 'ছবি মুছে ফেলা হয়েছে');
    }

    private function dropPhoto(?string $name): void
    {
        if ($name) {
            Storage::disk('local')->delete("hrm/photos/{$name}");
        }
    }

    public function statement(Request $request, Employee $employee, PayrollService $payroll): JsonResponse
    {
        $d = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);

        return $this->ok(['employee' => HrmView::employee($employee), 'from' => $d['from'], 'to' => $d['to']] + $payroll->statement($employee, $d['from'], $d['to']));
    }

    /** বিভাগ, পদ ও ছুটির ধরনের পুরো তালিকা একসাথে */
    public function updateSetup(Request $request): JsonResponse
    {
        $data = $request->validate(['departments' => ['present', 'array', 'max:100'], 'departments.*' => ['string', 'max:100', 'distinct'], 'designations' => ['present', 'array', 'max:100'],
            'designations.*' => ['string', 'max:100', 'distinct'], 'leave_types' => ['required', 'array', 'max:30'], 'leave_types.*.id' => ['nullable', 'integer'], 'leave_types.*.name' => ['required', 'string', 'max:60', 'distinct'],
            'leave_types.*.days_per_year' => ['required', 'integer', 'between:0,366'], 'leave_types.*.is_paid' => ['required', 'boolean'], 'leave_types.*.is_active' => ['required', 'boolean'],
            'settings.office_start' => ['required', 'date_format:H:i'], 'settings.office_end' => ['required', 'date_format:H:i', 'after:settings.office_start'], 'settings.late_after' => ['required', 'integer', 'between:0,240'],
            'settings.weekly_off' => ['present', 'array', 'max:6'], 'settings.weekly_off.*' => ['integer', 'between:0,6', 'distinct'], 'settings.gps_required' => ['required', 'boolean'],
            'settings.gps_radius' => ['required', 'integer', 'between:0,100000'], 'settings.deduct_absent' => ['required', 'boolean'], 'settings.late_days' => ['required', 'integer', 'between:0,31']],
            ['settings.office_end.after' => 'অফিস শেষের সময় শুরুর পরে হতে হবে']);
        DB::transaction(function () use ($data) {
            foreach (['departments' => [Department::class, 'department_id'], 'designations' => [Designation::class, 'designation_id']] as $key => [$model, $column]) {
                $used = $model::whereNotIn('name', $data[$key])->whereIn('id', Employee::withoutGlobalScopes()->whereNull('deleted_at')->select($column))->value('name');
                if ($used) {
                    throw ValidationException::withMessages([$key => "\"{$used}\" এ কর্মচারী আছে, বাদ দেওয়া যায় না"]);
                }
                $model::whereNotIn('name', $data[$key])->delete();
                foreach ($data[$key] as $name) {
                    $model::firstOrCreate(['name' => $name]);
                }
            }
            foreach ($data['leave_types'] as $row) { // পুরোনো ধরন মোছা হয় না, বন্ধ করা যায়
                LeaveType::updateOrCreate(empty($row['id']) ? ['name' => $row['name']] : ['id' => $row['id']], array_diff_key($row, ['id' => 1]));
            }
            foreach ($data['settings'] as $key => $value) {
                Setting::put(HrmSettings::GROUP, $key, $value);
            }
        });

        return $this->ok(null, 'সংরক্ষণ হয়েছে');
    }

    private function validated(Request $request, ?Employee $employee = null): array
    {
        $by = $request->user();
        $unique = fn (string $c) => Rule::unique('employees', $c)->ignore($employee?->id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'mobile' => ['nullable', 'regex:/^01[3-9]\d{8}$/'], 'code' => ['nullable', 'string', 'max:20', $unique('code')],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at'), $unique('user_id')],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'], 'department_id' => ['nullable', 'integer', 'exists:departments,id'], 'designation_id' => ['nullable', 'integer', 'exists:designations,id'],
            'nid_number' => ['nullable', 'regex:/^(\d{10}|\d{13}|\d{17})$/'], 'address' => ['nullable', 'string', 'max:255'], 'emergency_contact' => ['nullable', 'string', 'max:100'],
            'join_date' => ['required', 'date_format:Y-m-d'], 'left_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:join_date'],
            'device_user_id' => ['nullable', 'regex:/^\d{1,20}$/', $unique('device_user_id')], 'note' => ['nullable', 'string', 'max:500'],
        ] + ($by->can('payroll.manage') ? [
            'basic_salary' => ['required', 'numeric', 'between:0,99999999'], 'collection_percent' => ['nullable', 'numeric', 'between:0,100'], 'connection_bonus' => ['nullable', 'numeric', 'between:0,1000000'],
            'bank_account' => ['nullable', 'string', 'max:200'], 'salary_items' => ['nullable', 'array', 'max:20'], 'salary_items.*.name' => ['required', 'string', 'max:60'],
            'salary_items.*.type' => ['required', 'in:earning,deduction'], 'salary_items.*.calc' => ['required', 'in:fixed,percent'], 'salary_items.*.amount' => ['required', 'numeric', 'between:0,99999999'],
        ] : []), ['mobile.regex' => 'সঠিক মোবাইল নম্বর দিন', 'nid_number.regex' => 'NID ১০, ১৩ বা ১৭ অঙ্কের হয়', 'user_id.unique' => 'এই লগিন আরেক কর্মচারীর সাথে যুক্ত',
            'device_user_id.unique' => 'এই মেশিন নম্বর আরেকজনের', 'code.unique' => 'এই আইডি আরেকজনের', 'left_date.after_or_equal' => 'যোগ দেওয়ার পরের তারিখ দিন']);
        foreach (['collection_percent', 'connection_bonus'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] ??= 0;
            }
        }
        if ($employee && empty($data['code'])) {
            unset($data['code']);
        }
        if ($by->branch_id) {
            $data['branch_id'] = $by->branch_id;
        }
        if (! empty($data['user_id']) && $data['user_id'] !== $employee?->user_id && ! $by->seesBranch(User::find($data['user_id'])->branch_id)) {
            throw ValidationException::withMessages(['user_id' => 'এই ইউজার আপনার ব্রাঞ্চের নয়']);
        }
        $data['status'] = ! empty($data['left_date']) && $data['left_date'] <= today()->toDateString() ? 'left' : 'active';

        return $data;
    }
}
