<?php

namespace App\Modules\Hrm\Services;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Location;
use App\Modules\Hrm\Models\Attendance;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\Holiday;
use App\Modules\Hrm\Support\HrmSettings;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** হাজিরা: ফোন, মেশিনের ফাইল বা হাতে লেখা; দিনের প্রথম সময় = ঢোকা, শেষ সময় = বের হওয়া */
class AttendanceService
{
    /** ফোন থেকে; প্রথমবার ঢোকা, পরেরবার বের হওয়া */
    public function punch(Employee $employee, ?float $lat, ?float $lng, User $by): Attendance
    {
        $s = HrmSettings::all();
        if ($lat === null && ($s['gps_required'] || $s['gps_radius'] > 0)) {
            throw ValidationException::withMessages(['lat' => 'ফোনের লোকেশন চালু করে আবার চেষ্টা করুন']);
        }
        $branch = $employee->branch;
        $distance = $lat !== null && $branch?->lat !== null && $branch?->lng !== null ? Location::meters($lat, $lng, $branch->lat, $branch->lng) : null;
        if ($s['gps_radius'] > 0 && $distance !== null && $distance > $s['gps_radius']) {
            throw ValidationException::withMessages(['lat' => "আপনি অফিস থেকে {$distance} মিটার দূরে; {$s['gps_radius']} মিটারের মধ্যে এসে হাজিরা দিন"]);
        }

        return DB::transaction(function () use ($employee, $lat, $lng, $distance, $by) {
            Employee::withoutGlobalScopes()->lockForUpdate()->findOrFail($employee->id);
            $row = $this->row($employee, today());
            if ($row->check_in && $row->check_in->diffInSeconds(now()) < 60) {
                throw new ConflictHttpException('এইমাত্র হাজিরা দেওয়া হয়েছে');
            }
            $place = $row->check_in ? ['out_lat' => $lat, 'out_lng' => $lng] : ['lat' => $lat, 'lng' => $lng, 'distance' => $distance, 'source' => 'gps'];
            $this->addTime($row, now());
            $row->fill($place + ['updated_by' => $by->id])->save();

            return $row;
        });
    }

    /** হাতে বসানো বা ঠিক করা; status = null হলে সময় দেখে নিজে ঠিক হয় */
    public function set(Employee $employee, string $date, ?string $in, ?string $out, ?string $status, ?string $note, User $by): Attendance
    {
        $row = $this->row($employee, Carbon::parse($date));
        $row->check_in = $in ? Carbon::parse("{$date} {$in}") : null;
        $row->check_out = $out ? Carbon::parse("{$date} {$out}") : null;
        $row->status = $status ?? ($row->check_in ? $this->statusFor($row->check_in) : 'present');
        if ($row->status === 'absent' || $row->status === 'leave') {
            $row->check_in = $row->check_out = null;
        }
        if ($row->status !== 'leave') {
            $row->leave_request_id = null;
        }
        $row->fill(['source' => 'manual', 'note' => $note, 'updated_by' => $by->id])->save();

        return $row;
    }

    /**
     * হাজিরা মেশিনের ফাইল (ZKTeco attlog.dat বা CSV): প্রতি লাইনে মেশিনের নম্বর ও সময়।
     *
     * @return array{punches: int, days: int, unknown: list<string>, skipped: int}
     */
    public function import(string $text, User $by): array
    {
        $employees = Employee::whereNotNull('device_user_id')->get()->keyBy(fn ($e) => ltrim($e->device_user_id, '0') ?: '0');
        $days = [];
        $unknown = [];
        $skipped = $punches = 0;
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            if (trim($line) === '') {
                continue;
            }
            if (! preg_match('/^\W*(\d{1,20})\b/u', $line, $id)
                || ! preg_match('/(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})[ T,;\t"]+(\d{1,2}):(\d{2})(?::(\d{2}))?/', $line, $m)
                || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || $m[4] > 23 || $m[5] > 59) {
                $skipped++;

                continue;
            }
            $time = Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) ($m[6] ?? 0));
            $key = ltrim($id[1], '0') ?: '0';
            if (! $employee = $employees[$key] ?? null) {
                $unknown[$id[1]] = true;

                continue;
            }
            if ($time->isFuture()) {
                $skipped++;

                continue;
            }
            $days[$employee->id][$time->toDateString()][] = $time;
            $punches++;
        }
        DB::transaction(function () use ($days, $employees, $by) {
            $byId = $employees->keyBy('id');
            foreach ($days as $employeeId => $dates) {
                foreach ($dates as $date => $times) {
                    $row = $this->row($byId[$employeeId], Carbon::parse($date));
                    if ($row->exists && $row->source === 'manual') { // হাতে ঠিক করা দিন মেশিনের ফাইলে বদলায় না
                        continue;
                    }
                    foreach ($times as $time) {
                        $this->addTime($row, $time);
                    }
                    $row->fill(['source' => $row->source === 'gps' ? 'gps' : 'device', 'updated_by' => $by->id])->save();
                }
            }
        });

        return ['punches' => $punches, 'days' => array_sum(array_map('count', $days)), 'unknown' => array_map('strval', array_keys($unknown)), 'skipped' => $skipped];
    }

    public function row(Employee $employee, CarbonInterface $date): Attendance
    {
        return Attendance::where('employee_id', $employee->id)->whereDate('date', $date->toDateString())->first()
            ?? new Attendance(['employee_id' => $employee->id, 'date' => $date->toDateString()]);
    }

    private function addTime(Attendance $row, CarbonInterface $time): void
    {
        $all = collect([$row->check_in, $row->check_out, $time])->filter()->sortBy(fn ($t) => $t->timestamp)->values();
        $row->check_in = $all->first();
        $row->check_out = $all->last()->timestamp > $all->first()->timestamp ? $all->last() : null;
        $row->status = $this->statusFor($row->check_in);
        $row->leave_request_id = null; // ছুটির দিনে কাজে এলে উপস্থিত
    }

    private function statusFor(CarbonInterface $in): string
    {
        $s = HrmSettings::all();

        return $in->gt(Carbon::parse($in->toDateString().' '.$s['office_start'])->addMinutes((int) $s['late_after'] + 1)->subSecond()) ? 'late' : 'present';
    }

    // ── হিসাব ──

    /**
     * কোন কর্মচারীর কোন দিন কী: present / late / absent / leave / unpaid (বিনা বেতনে ছুটি) / off / holiday / none (যোগ দেওয়ার আগে বা চলে যাওয়ার পরে) / '' (এখনো আসেনি)।
     *
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array<string, array{status: string, row: ?Attendance}>>
     */
    public function sheet(Collection $employees, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = Attendance::with('employee:id')->whereIn('employee_id', $employees->pluck('id'))->whereBetween('date', [$from->toDateString(), $to->toDateString().' 23:59:59'])->get()
            ->groupBy('employee_id')->map(fn ($g) => $g->keyBy(fn ($r) => $r->date->toDateString()));
        $unpaid = DB::table('leave_requests')->join('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
            ->whereIn('leave_requests.id', $rows->flatten(1)->pluck('leave_request_id')->filter()->unique())->where('leave_types.is_paid', false)->pluck('leave_requests.id')->flip();
        $off = HrmSettings::all()['weekly_off'];
        $holidays = $this->holidays($from, $to);
        $today = today()->toDateString();
        $sheet = [];
        foreach ($employees as $e) {
            for ($d = Carbon::parse($from); $d->lte($to); $d->addDay()) {
                $date = $d->toDateString();
                $row = $rows[$e->id][$date] ?? null;
                $sheet[$e->id][$date] = ['row' => $row, 'status' => match (true) {
                    $date < $e->join_date->toDateString(), $e->left_date && $date > $e->left_date->toDateString() => 'none',
                    $row !== null => $row->status === 'leave' && isset($unpaid[$row->leave_request_id]) ? 'unpaid' : $row->status,
                    isset($holidays[$date]) => 'holiday',
                    in_array($d->dayOfWeek, $off, true) => 'off',
                    $date >= $today => '', // আজ এখনো আসতে পারে
                    default => 'absent',
                }];
            }
        }

        return $sheet;
    }

    /** @return array<string, int> */
    public static function count(array $days): array
    {
        return array_replace(['present' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0, 'unpaid' => 0, 'off' => 0, 'holiday' => 0], array_diff_key(array_count_values(array_column($days, 'status')), ['' => 1, 'none' => 1]));
    }

    /** @return array<string, string> তারিখ → নাম */
    public function holidays(CarbonInterface $from, CarbonInterface $to): array
    {
        return Holiday::whereBetween('date', [$from->toDateString(), $to->toDateString().' 23:59:59'])->get()->mapWithKeys(fn ($h) => [$h->date->toDateString() => $h->name])->all();
    }

    /** ছুটির মধ্যে কোন কোন দিন আসলে কাজের দিন @return list<string> */
    public function workingDays(CarbonInterface $from, CarbonInterface $to): array
    {
        $off = HrmSettings::all()['weekly_off'];
        $holidays = $this->holidays($from, $to);
        $days = [];
        for ($d = Carbon::parse($from); $d->lte($to); $d->addDay()) {
            if (! in_array($d->dayOfWeek, $off, true) && ! isset($holidays[$d->toDateString()])) {
                $days[] = $d->toDateString();
            }
        }

        return $days;
    }
}
