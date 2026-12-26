<?php

namespace App\Modules\Hrm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\Holiday;
use App\Modules\Hrm\Services\AttendanceService;
use App\Modules\Hrm\Services\HrmView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Studio → HRM → হাজিরা */
class AttendanceController extends Controller
{
    use ApiResponse;

    public function __construct(private AttendanceService $attendance) {}

    /** এক দিনে কে কখন এলো */
    public function day(Request $request): JsonResponse
    {
        $date = Carbon::parse($request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? today());
        $employees = $this->employees($date, $date);
        $sheet = $this->attendance->sheet($employees, $date, $date);
        $rows = $employees->map(fn (Employee $e) => HrmView::employee($e) + ['day' => $sheet[$e->id][$date->toDateString()]['status'], 'attendance' => HrmView::day($sheet[$e->id][$date->toDateString()]['row'])])->values();

        return $this->ok(['date' => $date->toDateString(), 'holiday' => $this->attendance->holidays($date, $date)[$date->toDateString()] ?? null,
            'counts' => AttendanceService::count($rows->map(fn ($r) => ['status' => $r['day']])->all()), 'waiting' => $rows->where('day', '')->count(), 'rows' => $rows]);
    }

    public function month(Request $request): JsonResponse
    {
        $from = Carbon::parse($request->validate(['month' => ['required', 'date_format:Y-m']])['month'].'-01');
        $to = $from->copy()->endOfMonth();
        $employees = $this->employees($from, $to);
        $sheet = $this->attendance->sheet($employees, $from, $to);

        return $this->ok(['month' => $from->format('Y-m'), 'days' => $from->daysInMonth, 'holidays' => $this->attendance->holidays($from, $to),
            'rows' => $employees->map(fn (Employee $e) => HrmView::employee($e) + ['days' => array_column($sheet[$e->id], 'status'), 'counts' => AttendanceService::count($sheet[$e->id])])->values()]);
    }

    public function set(Request $request): JsonResponse
    {
        $d = $request->validate(['employee_id' => ['required', 'integer'], 'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'status' => ['nullable', 'in:present,late,absent'],
            'in' => ['nullable', 'date_format:H:i', 'required_without:status'], 'out' => ['nullable', 'date_format:H:i', 'after:in'], 'note' => ['nullable', 'string', 'max:255']],
            ['date.before_or_equal' => 'আগামী দিনের হাজিরা দেওয়া যায় না', 'in.required_without' => 'ঢোকার সময় বা অবস্থা দিন', 'out.after' => 'বের হওয়ার সময় ঢোকার পরে হতে হবে']);
        $employee = Employee::findOrFail($d['employee_id']);
        $row = $this->attendance->set($employee, $d['date'], $d['in'] ?? null, $d['out'] ?? null, $d['status'] ?? null, $d['note'] ?? null, $request->user());
        AuditLogger::log('attendance_set', $employee, [], ['date' => $d['date'], 'status' => $row->status, 'in' => $d['in'] ?? null, 'out' => $d['out'] ?? null]);

        return $this->ok(null, 'হাজিরা লেখা হয়েছে');
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'extensions:dat,txt,csv,log']], ['file.extensions' => '.dat, .txt বা .csv ফাইল দিন']);
        $text = file_get_contents($request->file('file')->getRealPath());
        if (str_starts_with($text, "\xFF\xFE")) { // Windows এর কিছু সফটওয়্যার UTF-16 এ রাখে
            $text = mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE');
        }
        $result = $this->attendance->import(mb_scrub(ltrim($text, "\xEF\xBB\xBF"), 'UTF-8'), $request->user());
        AuditLogger::log('attendance_imported', null, [], array_diff_key($result, ['unknown' => 1]));

        return $this->ok($result, "{$result['punches']}টি হাজিরা ({$result['days']} দিনের) তোলা হয়েছে");
    }

    public function holidays(Request $request): JsonResponse
    {
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']])['year'] ?? today()->year);

        return $this->ok(Holiday::whereYear('date', $year)->orderBy('date')->get()->map(fn ($h) => ['id' => $h->id, 'date' => $h->date->toDateString(), 'name' => $h->name]));
    }

    public function storeHoliday(Request $request): JsonResponse
    {
        $d = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'name' => ['required', 'string', 'max:100']]);
        $to = Carbon::parse($d['to'] ?? $d['from']);
        abort_if(Carbon::parse($d['from'])->diffInDays($to) > 30, 422, 'একবারে ৩১ দিনের বেশি নয়');
        for ($day = Carbon::parse($d['from']); $day->lte($to); $day->addDay()) {
            $row = Holiday::whereDate('date', $day->toDateString())->first() ?? new Holiday(['date' => $day->toDateString()]);
            $row->fill(['name' => $d['name']])->save();
        }

        return $this->ok(null, 'ছুটির দিন যোগ হয়েছে', status: 201);
    }

    public function destroyHoliday(Holiday $holiday): JsonResponse
    {
        $holiday->delete();

        return $this->ok(null, 'মুছে ফেলা হয়েছে');
    }

    /** এই সময়ে যারা চাকরিতে ছিলেন */
    private function employees(Carbon $from, Carbon $to)
    {
        return Employee::with(['branch', 'department', 'designation', 'user'])->where('join_date', '<=', $to->toDateString().' 23:59:59')
            ->where(fn ($q) => $q->whereNull('left_date')->orWhere('left_date', '>=', $from->toDateString()))->orderBy('id')->get();
    }
}
