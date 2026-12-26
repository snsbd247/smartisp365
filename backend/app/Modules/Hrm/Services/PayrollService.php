<?php

namespace App\Modules\Hrm\Services;

use App\Modules\Accounts\Models\JournalLine;
use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Accounts\Services\Journal;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\Panel;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\EmployeeAdvance;
use App\Modules\Hrm\Models\PayrollRun;
use App\Modules\Hrm\Models\Payslip;
use App\Modules\Hrm\Models\SalaryAdjustment;
use App\Modules\Hrm\Support\HrmSettings;
use App\Modules\Notification\Services\Notify;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * মাসের বেতন: খসড়া → অনুমোদন (খরচ ও দেনা হিসাবে ওঠে) → টাকা দেওয়া (architecture.md §৭ থ)।
 * সব লাইন পূর্ণ টাকায় গোল করা, তাই যোগফল মেলে।
 */
class PayrollService
{
    public function __construct(private AttendanceService $attendance, private Journal $journal) {}

    /** নতুন খসড়া, বা আগের খসড়া নতুন করে হিসাব */
    public function build(string $month, User $by): PayrollRun
    {
        return DB::transaction(function () use ($month, $by) {
            $run = PayrollRun::where('month', $month)->where('status', '!=', 'cancelled')->lockForUpdate()->first();
            if ($run && $run->status !== 'draft') {
                throw new ConflictHttpException('এই মাসের বেতন আগেই অনুমোদন হয়েছে');
            }
            $from = Carbon::parse("{$month}-01");
            $to = $from->copy()->endOfMonth();
            $employees = Employee::withoutGlobalScopes()->whereNull('deleted_at')->where('join_date', '<=', $to)
                ->where(fn ($q) => $q->whereNull('left_date')->orWhere('left_date', '>=', $from->toDateString()))->with('advances')->orderBy('id')->get();
            if ($employees->isEmpty()) {
                throw new ConflictHttpException('এই মাসে কোনো কর্মচারী নেই');
            }
            $run ??= PayrollRun::create(['month' => $month, 'status' => 'draft', 'created_by' => $by->id]);
            $sheet = $this->attendance->sheet($employees, $from, $to);
            $adjustments = SalaryAdjustment::where('month', $month)->get()->groupBy('employee_id');
            $run->payslips()->delete();
            foreach ($employees as $e) {
                $run->payslips()->create(['employee_id' => $e->id, 'branch_id' => $e->branch_id] + $this->calculate($e, $from, $to, $sheet[$e->id], $adjustments[$e->id] ?? collect()));
            }
            $run->touch();

            return $run;
        });
    }

    /** @return array<string, mixed> payslips এর ঘর */
    private function calculate(Employee $e, CarbonInterface $from, CarbonInterface $to, array $days, iterable $adjustments): array
    {
        $s = HrmSettings::all();
        $total = count($days);
        $active = count(array_filter($days, fn ($d) => $d['status'] !== 'none'));
        $count = AttendanceService::count($days);
        $items = collect($e->salary_items ?? []);
        $value = fn (array $i) => $i['calc'] === 'percent' ? $e->basic_salary * $i['amount'] / 100 : (float) $i['amount'];
        $monthly = $e->basic_salary + $items->where('type', 'earning')->sum($value); // পুরো মাসের বেতন ও ভাতা
        $share = $active / $total; // মাসের মাঝে যোগ দিলে বা গেলে সেই কয় দিনের

        $earnings = [['key' => 'basic', 'amount' => round($e->basic_salary * $share)]];
        foreach ($items->where('type', 'earning') as $i) {
            $earnings[] = ['key' => 'item', 'name' => $i['name'], 'amount' => round($value($i) * $share)];
        }
        $commission = 0;
        if ($e->user_id && $e->collection_percent > 0) {
            $collected = (float) Payment::withoutGlobalScopes()->where('collected_by', $e->user_id)->where('status', 'verified')->whereBetween('paid_at', [$from, $to])->sum('amount');
            $commission += $amount = round($collected * $e->collection_percent / 100);
            $earnings[] = ['key' => 'collection', 'base' => $collected, 'percent' => $e->collection_percent, 'amount' => $amount];
        }
        if ($e->user_id && $e->connection_bonus > 0) {
            $done = WorkOrder::withoutGlobalScopes()->where('type', 'installation')->where('status', 'completed')->where('assigned_to', $e->user_id)->whereBetween('completed_at', [$from, $to])->count();
            $commission += $amount = round($done * $e->connection_bonus);
            $earnings[] = ['key' => 'connection', 'count' => $done, 'rate' => $e->connection_bonus, 'amount' => $amount];
        }

        $deductions = [];
        $perDay = $monthly / $total;
        if ($count['unpaid']) {
            $deductions[] = ['key' => 'unpaid', 'days' => $count['unpaid'], 'amount' => round($perDay * $count['unpaid'])];
        }
        if ($s['deduct_absent'] && $count['absent']) {
            $deductions[] = ['key' => 'absent', 'days' => $count['absent'], 'amount' => round($perDay * $count['absent'])];
        }
        if ($s['late_days'] > 0 && $cut = intdiv($count['late'], (int) $s['late_days'])) {
            $deductions[] = ['key' => 'late', 'days' => $cut, 'late' => $count['late'], 'amount' => round($perDay * $cut)];
        }
        foreach ($items->where('type', 'deduction') as $i) {
            $deductions[] = ['key' => 'item', 'name' => $i['name'], 'amount' => round($value($i))];
        }
        foreach ($adjustments as $a) {
            $line = ['key' => $a->type, 'name' => $a->note, 'amount' => round($a->amount)];
            $a->type === 'bonus' ? $earnings[] = $line : $deductions[] = $line;
        }
        $visible = fn (array $lines) => array_values(array_filter($lines, fn ($l) => $l['amount'] > 0 || $l['key'] === 'basic'));
        [$earnings, $deductions] = [$visible($earnings), $visible($deductions)];
        $gross = array_sum(array_column($earnings, 'amount'));
        $cut = min($gross, array_sum(array_column($deductions, 'amount'))); // পাওনার বেশি কাটা যায় না

        $room = $gross - $cut;
        $advances = [];
        foreach ($e->advances->where('status', 'open')->filter(fn ($a) => $a->date->lte($to))->sortBy('date') as $a) {
            if (($take = min($room, $a->monthly, $a->left())) > 0) {
                $advances[] = ['id' => $a->id, 'amount' => $take];
                $room = round($room - $take, 2);
            }
        }
        $recovery = round(array_sum(array_column($advances, 'amount')), 2);

        return ['gross' => $gross, 'commission' => $commission, 'deductions' => $cut, 'advance_recovery' => $recovery, 'net' => round($gross - $cut - $recovery, 2),
            'breakdown' => ['days' => ['total' => $total, 'active' => $active] + $count, 'earnings' => $earnings, 'deductions' => $deductions, 'advances' => $advances]];
    }

    /** খরচ ও দেনা হিসাবে ওঠে, অগ্রিম কমে; ব্রাঞ্চ ধরে আলাদা এন্ট্রি */
    public function approve(PayrollRun $run, User $by): PayrollRun
    {
        return DB::transaction(function () use ($run, $by) {
            $run = $this->lock($run, ['draft'], 'এই তালিকা আগেই অনুমোদন হয়েছে');
            $month = Carbon::parse("{$run->month}-01");
            if ($month->isFuture()) {
                throw new ConflictHttpException('মাস শুরু হওয়ার আগে অনুমোদন করা যায় না');
            }
            $slips = $run->payslips()->with('employee.user')->get();
            foreach ($slips as $slip) {
                foreach ($slip->breakdown['advances'] as $row) {
                    $advance = EmployeeAdvance::lockForUpdate()->findOrFail($row['id']);
                    if ($advance->status !== 'open' || $advance->left() < $row['amount']) {
                        throw new ConflictHttpException("{$slip->employee->name} এর অগ্রিম বদলেছে; আগে নতুন করে হিসাব করুন");
                    }
                    $advance->recovered = round($advance->recovered + $row['amount'], 2);
                    $advance->status = $advance->left() > 0 ? 'open' : 'closed';
                    $advance->save();
                }
            }
            $date = $month->copy()->endOfMonth()->min(today());
            foreach ($slips->groupBy(fn ($s) => (int) $s->branch_id) as $branch => $group) {
                $lines = [['salary', $group->sum(fn ($s) => $s->gross - $s->deductions)]];
                foreach ($group as $s) {
                    $lines[] = ['salary_payable', -$s->net, ['employee', $s->employee_id]];
                    $lines[] = ['staff_advance', -$s->advance_recovery, ['employee', $s->employee_id]];
                }
                $this->journal->post("payroll:{$run->id}:{$branch}", 'payroll', $date, "বেতন {$month->format('m-Y')}", $lines, $branch ?: null, $by->id);
            }
            $run->payslips()->where('net', '<=', 0)->update(['status' => 'paid', 'paid_on' => $date->toDateString()]); // দেওয়ার কিছু নেই
            $run->update(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now()]);
            $this->finish($run);
            foreach ($slips as $slip) {
                $this->tell($slip, "{$month->format('m-Y')} মাসের বেতন ঠিক হয়েছে: ৳".number_format($slip->net));
            }

            return $run;
        });
    }

    /** ভুল হলে পুরো তালিকা বাতিল (কাউকে টাকা দেওয়া হয়ে গেলে আগে সেটা বাতিল করতে হবে) */
    public function cancel(PayrollRun $run, User $by): void
    {
        DB::transaction(function () use ($run, $by) {
            $run = $this->lock($run, ['draft', 'approved', 'paid'], 'এই তালিকা আগেই বাতিল');
            if ($run->status === 'draft') {
                $run->payslips()->delete();
                $run->delete();

                return;
            }
            $slips = $run->payslips;
            if ($slips->contains(fn ($s) => $s->status === 'paid' && $s->net > 0)) {
                throw new ConflictHttpException('কাউকে বেতন দেওয়া হয়ে গেছে; আগে সেই পেমেন্ট বাতিল করুন');
            }
            foreach ($slips as $slip) {
                foreach ($slip->breakdown['advances'] as $row) {
                    $advance = EmployeeAdvance::lockForUpdate()->findOrFail($row['id']);
                    $advance->update(['recovered' => round($advance->recovered - $row['amount'], 2), 'status' => 'open']);
                }
            }
            foreach ($slips->map(fn ($s) => (int) $s->branch_id)->unique() as $branch) {
                $this->journal->reverse("payroll-rev:{$run->id}:{$branch}", "payroll:{$run->id}:{$branch}", today(), 'বেতন '.self::month($run).' বাতিল', $by->id);
            }
            $run->update(['status' => 'cancelled']);
        });
    }

    /** @param  list<int>|null  $ids  null = যাদের বাকি আছে সবাই; @return int কয়জন */
    public function pay(PayrollRun $run, ?array $ids, MoneyAccount $money, string $date, User $by): int
    {
        return DB::transaction(function () use ($run, $ids, $money, $date, $by) {
            $run = $this->lock($run, ['approved'], 'আগে বেতনের তালিকা অনুমোদন করুন');
            $slips = $run->payslips()->with('employee.user')->where('status', 'due')->when($ids, fn ($q) => $q->whereIn('id', $ids))->get();
            if ($slips->isEmpty()) {
                throw new ConflictHttpException('দেওয়ার মতো বাকি বেতন নেই');
            }
            foreach ($slips as $s) {
                $s->update(['status' => 'paid', 'money_account_id' => $money->id, 'paid_on' => $date, 'paid_by' => $by->id, 'pay_no' => $s->pay_no + 1]);
                $this->journal->post("payslip:{$s->id}:{$s->pay_no}", 'payroll', $date, "{$s->employee->name} এর বেতন ".self::month($run),
                    [['salary_payable', $s->net, ['employee', $s->employee_id]], [$money->account_id, -$s->net]], $s->branch_id, $by->id);
                AuditLogger::log('salary_paid', $run, [], ['employee' => $s->employee->name, 'amount' => $s->net, 'account' => $money->name]);
                $this->tell($s, self::month($run).' মাসের বেতন ৳'.number_format($s->net).' দেওয়া হয়েছে');
            }
            $this->finish($run);

            return $slips->count();
        });
    }

    public function unpay(Payslip $slip, User $by): void
    {
        DB::transaction(function () use ($slip, $by) {
            $run = $this->lock($slip->run, ['approved', 'paid'], 'এই তালিকা চালু নেই');
            $slip = Payslip::with('employee')->lockForUpdate()->findOrFail($slip->id);
            if ($slip->status !== 'paid' || ! $slip->pay_no) {
                throw new ConflictHttpException('এই বেতন এখনো দেওয়া হয়নি');
            }
            $this->journal->reverse("payslip-rev:{$slip->id}:{$slip->pay_no}", "payslip:{$slip->id}:{$slip->pay_no}", today(), "{$slip->employee->name} এর বেতন ".self::month($run).' দেওয়া বাতিল', $by->id);
            $slip->update(['status' => 'due', 'money_account_id' => null, 'paid_on' => null, 'paid_by' => null]);
            $run->update(['status' => 'approved']);
            AuditLogger::log('salary_payment_cancelled', $run, [], ['employee' => $slip->employee->name, 'amount' => $slip->net]);
        });
    }

    // ── অগ্রিম ──

    public function advance(Employee $employee, array $data, MoneyAccount $money, User $by): EmployeeAdvance
    {
        return DB::transaction(function () use ($employee, $data, $money, $by) {
            $advance = $employee->advances()->create(['date' => $data['date'], 'amount' => $data['amount'], 'monthly' => min($data['monthly'] ?? $data['amount'], $data['amount']),
                'money_account_id' => $money->id, 'note' => $data['note'] ?? null, 'status' => 'open', 'created_by' => $by->id]);
            $this->journal->post("advance:{$advance->id}", 'payroll', $advance->date, "{$employee->name} এর অগ্রিম",
                [['staff_advance', $advance->amount, ['employee', $employee->id]], [$money->account_id, -$advance->amount]], $employee->branch_id, $by->id);

            return $advance;
        });
    }

    public function cancelAdvance(EmployeeAdvance $advance, User $by): void
    {
        DB::transaction(function () use ($advance, $by) {
            $advance = EmployeeAdvance::with('employee')->lockForUpdate()->findOrFail($advance->id);
            if ($advance->status !== 'open' || $advance->recovered > 0) {
                throw new ConflictHttpException('এই অগ্রিম থেকে বেতন কাটা হয়ে গেছে, বাতিল করা যায় না');
            }
            $advance->update(['status' => 'cancelled']);
            $this->journal->reverse("advance-rev:{$advance->id}", "advance:{$advance->id}", today(), "{$advance->employee->name} এর অগ্রিম বাতিল", $by->id);
        });
    }

    /**
     * কর্মচারীর স্টেটমেন্ট: বেতন পাওনা বাড়ায়, পেমেন্ট ও অগ্রিম কমায়; ঋণাত্মক = অগ্রিম নেওয়া আছে।
     *
     * @return array{opening: float, closing: float, rows: list<array<string, mixed>>}
     */
    public function statement(Employee $employee, string $from, string $to): array
    {
        $lines = fn () => JournalLine::where('party_type', 'employee')->where('party_id', $employee->id)->whereIn('account_id', [$this->journal->id('salary_payable'), $this->journal->id('staff_advance')]);
        $balance = $opening = round((float) $lines()->where('date', '<', $from)->selectRaw('COALESCE(SUM(credit), 0) - COALESCE(SUM(debit), 0) AS b')->value('b'), 2);
        $rows = [];
        foreach ($lines()->with('entry:id,date,narration')->whereBetween('date', [$from, $to.' 23:59:59'])->orderBy('date')->orderBy('id')->get()->groupBy('journal_entry_id') as $group) {
            $net = round($group->sum('credit') - $group->sum('debit'), 2);
            $balance = round($balance + $net, 2);
            $rows[] = ['id' => $group[0]->journal_entry_id, 'date' => $group[0]->entry->date->toDateString(), 'narration' => $group[0]->entry->narration,
                'earned' => $net > 0 ? $net : null, 'paid' => $net < 0 ? -$net : null, 'balance' => $balance];
        }

        return ['opening' => $opening, 'closing' => $balance, 'rows' => $rows];
    }

    private static function month(PayrollRun $run): string
    {
        return substr($run->month, 5).'-'.substr($run->month, 0, 4);
    }

    private function finish(PayrollRun $run): void
    {
        if (! $run->payslips()->where('status', 'due')->exists()) {
            $run->update(['status' => 'paid']);
        }
    }

    private function lock(PayrollRun $run, array $statuses, string $message): PayrollRun
    {
        $run = PayrollRun::lockForUpdate()->findOrFail($run->id);
        if (! in_array($run->status, $statuses, true)) {
            throw new ConflictHttpException($message);
        }

        return $run;
    }

    private function tell(Payslip $slip, string $text): void
    {
        $user = $slip->employee->user;
        Notify::user($user, 'salary', $text, null, $user?->panel() === Panel::STAFF ? '/staff/hr' : '/studio/profile');
    }
}
