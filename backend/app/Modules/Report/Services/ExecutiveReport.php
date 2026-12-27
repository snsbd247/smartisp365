<?php

namespace App\Modules\Report\Services;

use App\Modules\Accounts\Services\AccountReports;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Support\Models\Ticket;
use Illuminate\Support\Carbon;

/** মালিকের ড্যাশবোর্ড: ১২ মাসের ব্যবসার চিত্র। টাকা billing.view এ, লাভ-ক্ষতি accounts.view এ, আর ব্রাঞ্চ/এলাকার ইউজার নিজের সীমায়। */
final class ExecutiveReport
{
    private const MONTHS = 12;

    public function __construct(private AccountReports $accounts, private ReportService $reports) {}

    public function build(User $user): array
    {
        $start = now()->startOfMonth()->subMonths(self::MONTHS - 1);
        $money = $user->can('billing.view');
        // জার্নালে ব্রাঞ্চ/এলাকার ভাগ নেই, তাই লাভ-ক্ষতি শুধু পুরো কোম্পানি দেখা ইউজার পায়
        $profit = $user->can('accounts.view') && ! $user->branch_id && ! $user->locationScope();

        // দিনভিত্তিক গুনে PHP তে মাসে জোড়া (MySQL ও sqlite এ একই)
        $daily = fn ($query, string $day, string $value) => $this->byMonth($query->selectRaw("{$day} AS day, {$value} AS v")->groupByRaw($day)->toBase()->get());
        $joined = 'COALESCE(connection_date, DATE(created_at))';
        $new = $daily(Customer::where('status', '!=', 'hotspot')->whereRaw("{$joined} >= ?", [$start->toDateString()]), $joined, 'COUNT(*)');
        $left = $daily(Customer::where('status', 'left')->where('left_at', '>=', $start->toDateString()), 'left_at', 'COUNT(*)');
        $running = Customer::whereNotIn('status', Customer::NOT_MONTHLY)->count();
        $billed = $paid = [];
        if ($money) {
            $period = 'COALESCE(period_start, DATE(created_at))';
            $billed = $daily(Invoice::where('status', '!=', 'cancelled')->whereRaw("{$period} >= ?", [$start->toDateString()]), $period, 'SUM(total)');
            $paid = $daily(Payment::where('status', 'verified')->where('paid_at', '>=', $start), 'DATE(paid_at)', 'SUM(amount)');
        }
        $books = $profit ? collect($this->accounts->build('months', ['from' => $start->toDateString()], $user)['rows'])->keyBy('month') : collect();

        $rows = [];
        $end = $running; // মাস শেষের কাস্টমার: আজ থেকে পিছনে হেঁটে
        for ($i = 0; $i < self::MONTHS; $i++) {
            $m = now()->startOfMonth()->subMonths($i)->format('Y-m');
            [$n, $l] = [(int) ($new[$m] ?? 0), (int) ($left[$m] ?? 0)];
            $before = $end - $n + $l;
            $rows[] = ['month' => $m, 'customers' => $end, 'new' => $n, 'left' => $l, 'churn' => $before > 0 ? round($l / $before * 100, 1) : 0.0]
                + ($money ? ['billed' => round($billed[$m] ?? 0, 2), 'collected' => round($paid[$m] ?? 0, 2), 'arpu' => $end > 0 ? round(($billed[$m] ?? 0) / $end, 2) : 0.0] : [])
                + ($profit ? ['income' => $books[$m]['income'] ?? 0, 'expense' => $books[$m]['expense'] ?? 0, 'profit' => $books[$m]['profit'] ?? 0] : []);
            $end = $before;
        }
        $rows = array_reverse($rows);

        $tickets = Ticket::where('created_at', '>=', now()->subDays(30));
        $solved = Ticket::where('resolved_at', '>=', now()->subDays(30))->toBase()->get(['created_at', 'resolved_at', 'sla_breached_at']);
        $areas = $this->reports->build('areas', [], $user)['rows'];
        $packages = $this->reports->build('packages', [], $user)['rows'];
        $hide = fn (array $list, array $keys) => $money ? $list : array_map(fn ($r) => array_diff_key($r, array_flip($keys)), $list);

        return [
            'months' => $rows,
            'due' => $money ? round((float) Customer::where('balance', '>', 0)->sum('balance'), 2) : null,
            'support' => [
                'opened' => (clone $tickets)->count(), 'solved' => $solved->count(),
                'hours' => $solved->isEmpty() ? null : round($solved->avg(fn ($t) => strtotime($t->resolved_at) - strtotime($t->created_at)) / 3600, 1),
                'late' => $solved->whereNotNull('sla_breached_at')->count(),
            ],
            'areas' => $hide(collect($areas)->sortByDesc($money ? 'collected' : 'customers')->take(10)->values()->all(), ['billed', 'collected', 'due']),
            'packages' => $hide(collect($packages)->sortByDesc($money ? 'monthly' : 'active')->take(10)->values()->all(), ['monthly', 'billed']),
        ];
    }

    /** @return array<string, float> 'YYYY-MM' => যোগফল */
    private function byMonth(iterable $rows): array
    {
        $sum = [];
        foreach ($rows as $row) {
            $month = Carbon::parse($row->day)->format('Y-m');
            $sum[$month] = ($sum[$month] ?? 0) + (float) $row->v;
        }

        return $sum;
    }
}
