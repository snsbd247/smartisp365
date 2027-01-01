<?php

namespace App\Modules\Report\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Customer\Models\ResellerTransaction;
use App\Modules\Package\Models\Package;
use App\Modules\Support\Models\Ticket;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Studio রিপোর্ট। প্রতিটি রিপোর্ট একই কাঠামো দেয়, তাই স্ক্রিন, প্রিন্ট ও Excel একই ডাটা থেকে আসে:
 *   columns = [{key, label, type}]  rows = [[key => মান]]  totals = [key => মান] | null  summary = [{key, label, value, type}]
 *   type: text / number / money / date / customer (customer_id দিয়ে প্রোফাইলের লিংক) / status / method
 * কাস্টমার, কানেকশন, বিল ও পেমেন্ট BranchScope দিয়ে ইউজারের ব্রাঞ্চ, রিসেলার ও জোন/এলাকার সীমায় থাকে।
 */
final class ReportService
{
    public const KEYS = ['dues', 'collection', 'areas', 'packages', 'resellers', 'customers', 'churn', 'expiry', 'usage', 'btrc', 'tickets'];

    public const TITLES = [
        'dues' => 'বকেয়ার বয়স',
        'collection' => 'কালেকশন',
        'areas' => 'এলাকাভিত্তিক হিসাব',
        'packages' => 'প্যাকেজভিত্তিক হিসাব',
        'resellers' => 'রিসেলারভিত্তিক হিসাব',
        'customers' => 'নতুন ও বন্ধ কাস্টমার',
        'churn' => 'কাস্টমার ছেড়ে যাওয়ার হার (Churn)',
        'expiry' => 'যাদের মেয়াদ শেষ হবে',
        'usage' => 'ডাটা ব্যবহার ও এফইউপি',
        'btrc' => 'BTRC গ্রাহক তালিকা',
        'tickets' => 'টিকেট ও সাপোর্ট',
    ];

    /** Excel এ বাংলা লেবেল (স্ক্রিনে frontend নিজের ভাষায় দেখায়) */
    public const STATUS_LABELS = ['active' => 'সক্রিয়', 'suspended' => 'স্থগিত', 'pending' => 'অপেক্ষমাণ', 'left' => 'বন্ধ', 'hotspot' => 'Hotspot',
        'free' => 'ফ্রি', 'disabled' => 'বন্ধ', 'inactive' => 'নিষ্ক্রিয়',
        'open' => 'খোলা', 'in_progress' => 'কাজ চলছে', 'resolved' => 'সমাধান হয়েছে', 'closed' => 'বন্ধ'];

    public const PRIORITY_LABELS = ['low' => 'কম', 'medium' => 'মাঝারি', 'high' => 'বেশি', 'urgent' => 'জরুরি'];

    public const SOURCE_LABELS = ['phone' => 'ফোন', 'office' => 'অফিসে এসে', 'staff' => 'স্টাফ', 'reseller' => 'রিসেলার', 'portal' => 'পোর্টাল'];

    public const SLA_LABELS = ['met' => 'সময়ের মধ্যে', 'late' => 'সময় পার', 'running' => 'চলছে'];

    public const METHOD_LABELS = ['cash' => 'ক্যাশ', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ', 'bank' => 'ব্যাংক',
        'reseller_balance' => 'রিসেলার ব্যালেন্স', 'deposit' => 'জামানত সমন্বয়', 'sslcommerz' => 'কার্ড (SSLCommerz)', 'rocket' => 'রকেট', 'upay' => 'উপায়', 'test' => 'টেস্ট'];

    /** কালেকশন রিপোর্টে যিনি নেননি (অনলাইন/সিস্টেম) */
    private const NO_COLLECTOR = 'অনলাইন / সিস্টেম';

    public function build(string $key, array $p, User $user): array
    {
        $report = match ($key) {
            'dues' => $this->dues($p),
            'collection' => $this->collection($p),
            'areas' => $this->areas($p),
            'packages' => $this->packages($p),
            'resellers' => $this->resellers($p, $user),
            'customers' => $this->customers($p),
            'churn' => $this->churn($p),
            'expiry' => $this->expiry($p),
            'usage' => $this->usage($p),
            'btrc' => $this->btrc($p),
            'tickets' => $this->tickets($p),
        };

        return ['key' => $key, 'title' => self::TITLES[$key]] + $report + ['period' => null, 'totals' => null, 'summary' => []];
    }

    // ── রিপোর্ট ─────────────────────────────────────────────

    /** খোলা বিলের বকেয়া, পরিশোধের শেষ তারিখ থেকে কত দিন পার হয়েছে সেই ভাগে */
    private function dues(array $p): array
    {
        $d = fn (int $days) => today()->subDays($days)->toDateString();
        $agg = Invoice::whereIn('status', Invoice::OPEN)->where('due', '>', 0)
            ->whereHas('customer', $this->customerFilter($p))
            ->selectRaw('customer_id, SUM(due) AS total, MIN(due_date) AS oldest,
                SUM(CASE WHEN due_date >= ? THEN due ELSE 0 END) AS d30,
                SUM(CASE WHEN due_date < ? AND due_date >= ? THEN due ELSE 0 END) AS d60,
                SUM(CASE WHEN due_date < ? AND due_date >= ? THEN due ELSE 0 END) AS d90,
                SUM(CASE WHEN due_date < ? THEN due ELSE 0 END) AS d90p', [$d(30), $d(30), $d(60), $d(60), $d(90), $d(90)])
            ->groupBy('customer_id')->get();
        $customers = $this->loadCustomers($agg->pluck('customer_id'));

        $rows = $agg->map(fn ($r) => $this->customerCells($customers[$r->customer_id] ?? null, $r->customer_id) + [
            'd30' => $this->money($r->d30), 'd60' => $this->money($r->d60), 'd90' => $this->money($r->d90), 'd90p' => $this->money($r->d90p),
            'total' => $this->money($r->total), 'oldest' => substr((string) $r->oldest, 0, 10),
        ])->sortByDesc('total')->values();

        return [
            'columns' => [...$this->customerColumns(), $this->col('d30', '০–৩০ দিন', 'money'), $this->col('d60', '৩১–৬০ দিন', 'money'),
                $this->col('d90', '৬১–৯০ দিন', 'money'), $this->col('d90p', '৯০+ দিন', 'money'), $this->col('total', 'মোট বকেয়া', 'money'),
                $this->col('oldest', 'সবচেয়ে পুরোনো বিলের শেষ তারিখ', 'date')],
            'rows' => $rows->all(),
            'totals' => $this->sums($rows, ['d30', 'd60', 'd90', 'd90p', 'total']),
            'summary' => [
                $this->stat('due_customers', 'বকেয়া কাস্টমার', $rows->count(), 'number'),
                $this->stat('total', 'মোট বকেয়া', $this->money($rows->sum('total')), 'money'),
                $this->stat('d90p', '৯০ দিনের বেশি পুরোনো', $this->money($rows->sum('d90p')), 'money'),
            ],
            'as_of' => today()->toDateString(),
        ];
    }

    /** তারিখ, কালেক্টর বা মাধ্যম অনুযায়ী জমা; অথবা প্রতিটি পেমেন্ট */
    private function collection(array $p): array
    {
        [$from, $to] = $this->period($p);
        $base = fn () => Payment::where('status', 'verified')->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($p['method'] ?? null, fn ($q, $m) => $q->where('method', $m))
            ->when($p['collector_id'] ?? null, fn ($q, $id) => $q->where('collected_by', $id))
            ->when($this->filtersCustomers($p), fn ($q) => $q->whereHas('customer', $this->customerFilter($p)));
        $group = $p['group_by'] ?? 'day';
        $count = $this->col('count', 'পেমেন্ট সংখ্যা', 'number');
        $amount = $this->col('amount', 'টাকা', 'money');

        if ($group === 'detail') {
            $rows = $base()->with(['customer:id,code,name,mobile,area_id,zone_id', 'customer.area:id,name', 'customer.zone:id,name', 'collector:id,name'])
                ->orderBy('paid_at')->orderBy('id')->get()
                ->map(fn (Payment $pay) => [
                    'paid_at' => $pay->paid_at->toDateString(), 'receipt_no' => $pay->receipt_no,
                ] + $this->customerCells($pay->customer, $pay->customer_id) + [
                    'method' => $pay->method, 'reference' => $pay->reference, 'collector' => $pay->collector?->name ?? self::NO_COLLECTOR,
                    'amount' => $this->money($pay->amount),
                ]);
            $columns = [$this->col('paid_at', 'তারিখ', 'date'), $this->col('receipt_no', 'রসিদ'), ...$this->customerColumns(),
                $this->col('method', 'মাধ্যম', 'method'), $this->col('reference', 'রেফারেন্স'), $this->col('collector', 'কে নিয়েছে'), $amount];
        } elseif ($group === 'collector') {
            $agg = $base()->selectRaw('collected_by, COUNT(*) AS n, SUM(amount) AS amount')->groupBy('collected_by')->get();
            $names = User::withTrashed()->whereIn('id', $agg->pluck('collected_by')->filter())->pluck('name', 'id');
            $rows = $agg->map(fn ($r) => ['collector' => $r->collected_by ? ($names[$r->collected_by] ?? '—') : self::NO_COLLECTOR,
                'count' => (int) $r->n, 'amount' => $this->money($r->amount)])->sortByDesc('amount')->values();
            $columns = [$this->col('collector', 'কে নিয়েছে'), $count, $amount];
        } elseif ($group === 'method') {
            $rows = $base()->selectRaw('method, COUNT(*) AS n, SUM(amount) AS amount')->groupBy('method')->get()
                ->map(fn ($r) => ['method' => $r->method, 'count' => (int) $r->n, 'amount' => $this->money($r->amount)])->sortByDesc('amount')->values();
            $columns = [$this->col('method', 'মাধ্যম', 'method'), $count, $amount];
        } else {
            $days = $base()->selectRaw('DATE(paid_at) AS day, COUNT(*) AS n, SUM(amount) AS amount')
                ->groupByRaw('DATE(paid_at)')->orderByRaw('DATE(paid_at)')->get()
                ->map(fn ($r) => ['day' => substr((string) $r->day, 0, 10), 'count' => (int) $r->n, 'amount' => $this->money($r->amount)]);
            if ($group === 'month') {
                $rows = $days->groupBy(fn ($r) => substr($r['day'], 0, 7))->map(fn ($g, $m) => [
                    'month' => $m, 'count' => $g->sum('count'), 'amount' => $this->money($g->sum('amount')),
                ])->values();
                $columns = [$this->col('month', 'মাস'), $count, $amount];
            } else {
                $rows = $days;
                $columns = [$this->col('day', 'তারিখ', 'date'), $count, $amount];
            }
        }

        $total = $this->money($rows->sum('amount'));
        $n = $group === 'detail' ? $rows->count() : $rows->sum('count');

        return [
            'columns' => $columns,
            'rows' => $rows->values()->all(),
            'totals' => $group === 'detail' ? ['amount' => $total] : ['count' => $n, 'amount' => $total],
            'summary' => [$this->stat('payments', 'মোট পেমেন্ট', $n, 'number'), $this->stat('amount', 'মোট জমা', $total, 'money')],
            'period' => $this->periodOut($from, $to),
        ];
    }

    /** জোন ও এলাকা অনুযায়ী কাস্টমার, সময়কালের বিল ও জমা, বর্তমান বকেয়া */
    private function areas(array $p): array
    {
        [$from, $to] = $this->period($p);
        $customers = Customer::where($this->customerFilter($p))->where('status', '!=', 'hotspot')
            ->toBase()->get(['id', 'zone_id', 'area_id', 'status', 'balance']);
        $zones = Zone::pluck('name', 'id');
        $areas = Area::pluck('name', 'id');
        $billed = $this->billedByCustomer($p, $from, $to);
        $paid = $this->paidByCustomer($p, $from, $to);

        $rows = $customers->groupBy(fn ($c) => ($c->zone_id ?? 0).'-'.($c->area_id ?? 0))->map(function (Collection $group) use ($billed, $paid, $zones, $areas) {
            $first = $group->first();
            $live = $group->where('status', '!=', 'left');

            return [
                'zone' => $zones[$first->zone_id] ?? '—',
                'area' => $areas[$first->area_id] ?? '—',
                'customers' => $live->count(),
                'active' => $live->where('status', 'active')->count(),
                'suspended' => $live->where('status', 'suspended')->count(),
                'billed' => $this->money($group->sum(fn ($c) => $billed[$c->id] ?? 0)),
                'collected' => $this->money($group->sum(fn ($c) => $paid[$c->id] ?? 0)),
                'due' => $this->money($group->sum(fn ($c) => max(0, (float) $c->balance))),
            ];
        })->sortBy(fn ($r) => $r['zone'].'|'.$r['area'])->values();

        return [
            'columns' => [$this->col('zone', 'জোন'), $this->col('area', 'এলাকা'), $this->col('customers', 'কাস্টমার', 'number'),
                $this->col('active', 'সক্রিয়', 'number'), $this->col('suspended', 'স্থগিত', 'number'),
                $this->col('billed', 'বিল (সময়কালে)', 'money'), $this->col('collected', 'জমা (সময়কালে)', 'money'), $this->col('due', 'বর্তমান বকেয়া', 'money')],
            'rows' => $rows->all(),
            'totals' => $this->sums($rows, ['customers', 'active', 'suspended', 'billed', 'collected', 'due']),
            'period' => $this->periodOut($from, $to),
        ];
    }

    /** প্যাকেজ অনুযায়ী কানেকশন, মাসিক আয়ের হিসাব, সময়কালের নতুন কানেকশন ও বিল */
    private function packages(array $p): array
    {
        [$from, $to] = $this->period($p);
        $services = CustomerService::where('status', '!=', 'disabled')
            ->whereHas('customer', fn (Builder $q) => $this->customerFilter($p)($q->where('status', '!=', 'left')))
            ->toBase()->get(['id', 'package_id', 'status', 'monthly_fee', 'discount', 'created_at']);
        [$start, $end] = [$from->copy()->startOfDay()->toDateTimeString(), $to->copy()->endOfDay()->toDateTimeString()];
        $packageOf = CustomerService::withTrashed()->whereHas('customer', $this->customerFilter($p))->pluck('package_id', 'id');
        $billed = Invoice::where('status', '!=', 'cancelled')->whereNotNull('customer_service_id')
            ->where($this->invoicePeriod($from, $to))->whereHas('customer', $this->customerFilter($p))
            ->selectRaw('customer_service_id, SUM(total) AS total')->groupBy('customer_service_id')->pluck('total', 'customer_service_id');
        $billedByPackage = [];
        foreach ($billed as $serviceId => $total) {
            $pkg = $packageOf[$serviceId] ?? null;
            $billedByPackage[$pkg] = ($billedByPackage[$pkg] ?? 0) + (float) $total;
        }
        $byPackage = $services->groupBy('package_id');

        $rows = Package::orderBy('price')->orderBy('name')
            ->when($p['package_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->get(['id', 'name', 'price', 'status'])
            // বন্ধ প্যাকেজ শুধু তখনই, যখন তাতে এখনো কানেকশন বা সময়কালে বিল আছে
            ->filter(fn (Package $pkg) => $pkg->status === 'active' || isset($byPackage[$pkg->id]) || isset($billedByPackage[$pkg->id]))
            ->map(function (Package $pkg) use ($byPackage, $billedByPackage, $start, $end) {
                $list = $byPackage[$pkg->id] ?? collect();
                $active = $list->where('status', 'active');

                return [
                    'package' => $pkg->name,
                    'price' => $this->money($pkg->price),
                    'active' => $active->count(),
                    'suspended' => $list->where('status', 'suspended')->count(),
                    'new' => $list->whereBetween('created_at', [$start, $end])->count(),
                    'monthly' => $this->money($active->sum(fn ($s) => max(0, (float) ($s->monthly_fee ?? $pkg->price) - (float) $s->discount))),
                    'billed' => $this->money($billedByPackage[$pkg->id] ?? 0),
                ];
            })->values();

        return [
            'columns' => [$this->col('package', 'প্যাকেজ'), $this->col('price', 'দাম', 'money'), $this->col('active', 'চালু কানেকশন', 'number'),
                $this->col('suspended', 'স্থগিত', 'number'), $this->col('new', 'নতুন (সময়কালে)', 'number'),
                $this->col('monthly', 'চালু কানেকশনের মাসিক বিল', 'money'), $this->col('billed', 'বিল (সময়কালে)', 'money')],
            'rows' => $rows->all(),
            'totals' => $this->sums($rows, ['active', 'suspended', 'new', 'monthly', 'billed']),
            'period' => $this->periodOut($from, $to),
        ];
    }

    /** রিসেলার অনুযায়ী কাস্টমার, সময়কালের রিচার্জ/টপ-আপ/কমিশন, বকেয়া ও ব্যালেন্স */
    private function resellers(array $p, User $user): array
    {
        [$from, $to] = $this->period($p);
        $stats = Customer::whereNotNull('reseller_id')->where($this->customerFilter($p))
            ->selectRaw("reseller_id, SUM(CASE WHEN status != 'left' THEN 1 ELSE 0 END) AS customers,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active, SUM(CASE WHEN balance > 0 THEN balance ELSE 0 END) AS due")
            ->groupBy('reseller_id')->get()->keyBy('reseller_id');
        $resellers = Reseller::when($user->branch_id ?? ($p['branch_id'] ?? null), fn ($q, $b) => $q->where('branch_id', $b))
            ->when($p['reseller_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            // জোন/এলাকায় সীমিত ইউজার, বা জোন/এলাকা দিয়ে ছাঁকলে: শুধু ওই কাস্টমারদের রিসেলার
            ->when($user->locationScope() || ($p['zone_id'] ?? null) || ($p['area_id'] ?? null) || ($p['package_id'] ?? null),
                fn ($q) => $q->whereIn('id', $stats->keys()))
            ->orderBy('name')->get(['id', 'name', 'status', 'balance']);
        $tx = ResellerTransaction::whereIn('reseller_id', $resellers->pluck('id'))
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->selectRaw('reseller_id, type, SUM(credit) AS credit, SUM(debit) AS debit')->groupBy('reseller_id', 'type')->get()->groupBy('reseller_id');

        $rows = $resellers->map(function (Reseller $r) use ($stats, $tx) {
            $t = ($tx[$r->id] ?? collect())->keyBy('type');

            return [
                'reseller' => $r->name,
                'status' => $r->status,
                'customers' => (int) ($stats[$r->id]->customers ?? 0),
                'active' => (int) ($stats[$r->id]->active ?? 0),
                'topup' => $this->money($t['topup']->credit ?? 0),
                'recharge' => $this->money($t['recharge']->debit ?? 0),
                'commission' => $this->money($t['commission']->credit ?? 0),
                'customer_due' => $this->money($stats[$r->id]->due ?? 0),
                'balance' => $this->money($r->balance),
            ];
        })->values();

        return [
            'columns' => [$this->col('reseller', 'রিসেলার'), $this->col('status', 'স্ট্যাটাস', 'status'), $this->col('customers', 'কাস্টমার', 'number'),
                $this->col('active', 'সক্রিয়', 'number'), $this->col('topup', 'টপ-আপ (সময়কালে)', 'money'),
                $this->col('recharge', 'রিচার্জ (সময়কালে)', 'money'), $this->col('commission', 'কমিশন (সময়কালে)', 'money'),
                $this->col('customer_due', 'কাস্টমারের বকেয়া', 'money'), $this->col('balance', 'বর্তমান ব্যালেন্স', 'money')],
            'rows' => $rows->all(),
            'totals' => $this->sums($rows, ['customers', 'active', 'topup', 'recharge', 'commission', 'customer_due', 'balance']),
            'period' => $this->periodOut($from, $to),
        ];
    }

    /** সময়কালে নতুন যুক্ত বা বন্ধ হওয়া কাস্টমার */
    private function customers(array $p): array
    {
        [$from, $to] = $this->period($p);
        $left = ($p['type'] ?? 'new') === 'left';
        $dateKey = $left ? 'left_at' : 'connection_date';
        $start = $from->toDateString();
        $end = $to->copy()->addDay()->toDateString(); // শেষ দিনসহ
        $newQuery = fn () => Customer::where($this->customerFilter($p))->where('status', '!=', 'hotspot')
            ->whereRaw('COALESCE(connection_date, DATE(created_at)) >= ? AND COALESCE(connection_date, DATE(created_at)) < ?', [$start, $end]);
        $leftQuery = fn () => Customer::where($this->customerFilter($p))->where('status', 'left')->where('left_at', '>=', $start)->where('left_at', '<', $end);
        $newCount = $newQuery()->count();
        $leftCount = $leftQuery()->count();

        $list = ($left ? $leftQuery() : $newQuery())
            ->with(['area:id,name', 'zone:id,name', 'reseller:id,name', 'services.package:id,name'])
            ->orderBy($left ? 'left_at' : 'connection_date')->orderBy('id')
            ->get(['id', 'code', 'name', 'mobile', 'zone_id', 'area_id', 'reseller_id', 'status', 'connection_date', 'left_at', 'created_at']);
        $rows = $list->map(fn (Customer $c) => $this->customerCells($c, $c->id) + [
            'package' => $c->services->map(fn ($s) => $s->package?->name)->filter()->unique()->implode(', '),
            'reseller' => $c->reseller?->name,
            $dateKey => ($left ? $c->left_at : ($c->connection_date ?? $c->created_at))?->toDateString(),
            'status' => $c->status,
        ]);

        return [
            'columns' => [...$this->customerColumns(), $this->col('package', 'প্যাকেজ'), $this->col('reseller', 'রিসেলার'),
                $this->col($dateKey, $left ? 'বন্ধের তারিখ' : 'সংযোগের তারিখ', 'date'), $this->col('status', 'স্ট্যাটাস', 'status')],
            'rows' => $rows->all(),
            'summary' => [
                $this->stat('new', 'নতুন কাস্টমার', $newCount, 'number'),
                $this->stat('left', 'বন্ধ হয়েছে', $leftCount, 'number'),
                $this->stat('net', 'নিট বৃদ্ধি', $newCount - $leftCount, 'number'),
            ],
            'period' => $this->periodOut($from, $to),
        ];
    }

    /** সময়কালে যাদের কানেকশনের মেয়াদ শেষ হবে (আগে থেকে ঠিক না করলে আজ থেকে ৭ দিন) */
    private function expiry(array $p): array
    {
        [$from, $to] = $this->period($p, today(), today()->addDays(7));
        $services = CustomerService::with(['customer:id,code,name,mobile,zone_id,area_id,balance', 'customer.area:id,name', 'customer.zone:id,name', 'package:id,name'])
            ->whereIn('status', ['active', 'suspended'])
            ->whereBetween('expiry_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->whereHas('customer', fn (Builder $q) => $this->customerFilter($p)($q->whereNotIn('status', ['free', 'left'])))
            ->orderBy('expiry_at')->orderBy('id')->get();

        $rows = $services->map(fn (CustomerService $s) => ['expiry' => $s->expiry_at->toDateString()] + $this->customerCells($s->customer, $s->customer_id) + [
            'package' => $s->package?->name, 'username' => $s->username, 'status' => $s->status,
            'due' => $this->money(max(0, (float) $s->customer?->balance)),
        ]);

        return [
            'columns' => [$this->col('expiry', 'মেয়াদ শেষ', 'date'), ...$this->customerColumns(), $this->col('package', 'প্যাকেজ'),
                $this->col('username', 'ইউজারনেম'), $this->col('status', 'স্ট্যাটাস', 'status'), $this->col('due', 'বকেয়া', 'money')],
            'rows' => $rows->all(),
            'totals' => $this->sums($rows, ['due']),
            'summary' => [$this->stat('connections', 'কানেকশন', $rows->count(), 'number')],
            'period' => $this->periodOut($from, $to),
        ];
    }

    /** BTRC এর জন্য চালু গ্রাহকের তালিকা (সাধারণ ফরম্যাট; BTRC এর নির্দিষ্ট ফরম্যাট পেলে মেলানো হবে) */
    private function btrc(array $p): array
    {
        $services = CustomerService::with(['customer:id,code,name,father_name,mobile,address,zone_id,area_id,status,connection_date,created_at',
            'customer.area:id,name', 'customer.zone:id,name', 'package:id,name,download_kbps,upload_kbps'])
            ->where('status', '!=', 'disabled')
            ->whereHas('customer', fn (Builder $q) => $this->customerFilter($p)($q->where('status', '!=', 'left')))
            ->orderBy('customer_id')->orderBy('id')->get();

        $mbps = fn (?int $kbps) => $kbps ? round($kbps / 1000, 1) : null;
        $rows = $services->map(fn (CustomerService $s) => [
            'customer_id' => $s->customer_id,
            'code' => $s->customer?->code, 'name' => $s->customer?->name, 'father_name' => $s->customer?->father_name,
            'mobile' => $s->customer?->mobile, 'address' => $s->customer?->address,
            'zone' => $s->customer?->zone?->name, 'area' => $s->customer?->area?->name,
            'connection_type' => strtoupper((string) $s->connection_type), 'package' => $s->package?->name,
            'download' => $mbps($s->package?->download_kbps), 'upload' => $mbps($s->package?->upload_kbps),
            'ip_address' => $s->ip_address, 'mac_address' => $s->mac_address,
            'connection_date' => ($s->customer?->connection_date ?? $s->customer?->created_at)?->toDateString(),
            'status' => $s->status,
        ]);

        return [
            'columns' => [$this->col('code', 'কাস্টমার আইডি'), $this->col('name', 'নাম', 'customer'), $this->col('father_name', 'পিতার নাম'),
                $this->col('mobile', 'মোবাইল'), $this->col('address', 'ঠিকানা'), $this->col('zone', 'জোন'), $this->col('area', 'এলাকা'),
                $this->col('connection_type', 'কানেকশনের ধরন'), $this->col('package', 'প্যাকেজ'), $this->col('download', 'ডাউনলোড (Mbps)', 'number'),
                $this->col('upload', 'আপলোড (Mbps)', 'number'), $this->col('ip_address', 'IP'), $this->col('mac_address', 'MAC'),
                $this->col('connection_date', 'সংযোগের তারিখ', 'date'), $this->col('status', 'স্ট্যাটাস', 'status')],
            'rows' => $rows->all(),
            'summary' => [
                $this->stat('subscribers', 'গ্রাহক', $services->pluck('customer_id')->unique()->count(), 'number'),
                $this->stat('connections', 'কানেকশন', $services->count(), 'number'),
            ],
        ];
    }

    // ── সহায়ক ─────────────────────────────────────────────

    /** ব্রাঞ্চ, জোন, এলাকা (সাব-এলাকাসহ), রিসেলার ও প্যাকেজ দিয়ে কাস্টমার ছাঁকা */
    /** সময়কালে খোলা টিকেট: ধরন, দায়িত্বপ্রাপ্ত, এলাকা বা উৎস ধরে; অথবা প্রতিটা টিকেট। SLA মানা/পার ও রেটিং */
    private function tickets(array $p): array
    {
        [$from, $to] = $this->period($p);
        $group = in_array($p['group_by'] ?? null, ['category', 'assignee', 'area', 'source', 'detail'], true) ? $p['group_by'] : 'category';
        $tickets = Ticket::query()
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($p['branch_id'] ?? null, fn ($q, $id) => $q->where('branch_id', $id))
            ->when($p['zone_id'] ?? null, fn ($q, $id) => $q->where('zone_id', $id))
            ->when($p['area_id'] ?? null, fn ($q, $id) => $q->whereIn('area_id', Area::query()->select('id')->where('id', $id)->orWhere('parent_id', $id)))
            ->when($p['reseller_id'] ?? null, fn ($q, $id) => $q->where('reseller_id', $id))
            ->with(['category:id,name', 'assignee:id,name', 'area:id,name', 'zone:id,name', 'customer:id,code,name,mobile,area_id,zone_id',
                'customer.area:id,name', 'customer.zone:id,name'])
            ->orderBy('id')->get();
        $done = fn (Ticket $t) => in_array($t->status, ['resolved', 'closed'], true);
        $late = fn (Ticket $t) => $t->sla_breached_at !== null || $t->isOverdue();
        $hours = fn (Ticket $t) => $t->resolved_at ? round($t->created_at->diffInMinutes($t->resolved_at) / 60, 1) : null;

        if ($group === 'detail') {
            $rows = $tickets->map(fn (Ticket $t) => array_merge([
                'number' => $t->number, 'created' => $t->created_at->toDateString(),
            ], $this->customerCells($t->customer, $t->customer_id), [
                'area' => $t->customer?->area?->name ?? $t->customer?->zone?->name ?? $t->area?->name ?? $t->zone?->name,
                'category' => $t->category?->name ?? '—', 'subject' => $t->subject, 'priority' => $t->priority, 'status' => $t->status,
                'assignee' => $t->assignee?->name, 'hours' => $hours($t), 'sla' => $late($t) ? 'late' : ($done($t) ? 'met' : 'running'),
                'rating' => $t->rating,
            ]));
            $columns = [$this->col('number', 'টিকেট'), $this->col('created', 'খোলার তারিখ', 'date'), ...$this->customerColumns(),
                $this->col('category', 'ধরন'), $this->col('subject', 'বিষয়'), $this->col('priority', 'অগ্রাধিকার', 'priority'),
                $this->col('status', 'অবস্থা', 'status'), $this->col('assignee', 'দায়িত্বে'), $this->col('hours', 'সমাধানে ঘণ্টা', 'number'),
                $this->col('sla', 'সময়সীমা', 'sla'), $this->col('rating', 'রেটিং', 'number')];
            $totals = null;
        } else {
            [$key, $label, $type, $name] = match ($group) {
                'assignee' => ['assignee', 'দায়িত্বে', 'text', fn (Ticket $t) => $t->assignee?->name ?? 'কাউকে দেওয়া হয়নি'],
                'area' => ['area', 'এলাকা', 'text', fn (Ticket $t) => $t->area?->name ?? $t->zone?->name ?? 'এলাকা ছাড়া'],
                'source' => ['source', 'কোথা থেকে', 'source', fn (Ticket $t) => $t->source],
                default => ['category', 'ধরন', 'text', fn (Ticket $t) => $t->category?->name ?? 'ধরন ছাড়া'],
            };
            $rows = $tickets->groupBy($name)->map(function (Collection $g, $groupName) use ($key, $done, $late, $hours) {
                $solved = $g->filter($done);
                $rated = $g->whereNotNull('rating');

                return [
                    $key => $groupName, 'tickets' => $g->count(), 'open_count' => $g->filter(fn (Ticket $t) => $t->isActive())->count(),
                    'solved' => $solved->count(), 'met' => $solved->reject($late)->count(), 'late' => $g->filter($late)->count(),
                    'avg_hours' => $solved->count() ? round($solved->avg($hours), 1) : null,
                    'rated' => $rated->count(), 'avg_rating' => $rated->count() ? round($rated->avg('rating'), 1) : null,
                ];
            })->sortByDesc('tickets')->values();
            $columns = [$this->col($key, $label, $type), $this->col('tickets', 'মোট টিকেট', 'number'), $this->col('open_count', 'কাজ বাকি', 'number'),
                $this->col('solved', 'সমাধান', 'number'), $this->col('met', 'সময়ের মধ্যে', 'number'), $this->col('late', 'সময় পার', 'number'),
                $this->col('avg_hours', 'গড় ঘণ্টা', 'number'), $this->col('rated', 'রেটিং পেয়েছে', 'number'), $this->col('avg_rating', 'গড় রেটিং', 'number')];
            $totals = $this->sums($rows, ['tickets', 'open_count', 'solved', 'met', 'late', 'rated']);
        }

        $solved = $tickets->filter($done);
        $rated = $tickets->whereNotNull('rating');

        return [
            'columns' => $columns,
            'rows' => $rows->values()->all(),
            'totals' => $totals,
            'summary' => [
                $this->stat('tickets', 'মোট টিকেট', $tickets->count(), 'number'),
                $this->stat('open_tickets', 'কাজ বাকি', $tickets->filter(fn (Ticket $t) => $t->isActive())->count(), 'number'),
                $this->stat('late', 'সময় পার', $tickets->filter($late)->count(), 'number'),
                $this->stat('avg_hours', 'গড় সমাধানের সময় (ঘণ্টা)', $solved->count() ? round($solved->avg($hours), 1) : 0, 'number'),
                $this->stat('avg_rating', 'গড় রেটিং', $rated->count() ? round($rated->avg('rating'), 1) : 0, 'number'),
            ],
            'period' => $this->periodOut($from, $to),
        ];
    }

    /** মাসে মাসে কতজন ছিল, কতজন নতুন এলো, কতজন ছেড়ে গেল ও ছেড়ে যাওয়ার হার */
    private function churn(array $p): array
    {
        [$from, $to] = $this->period($p, now()->subMonths(11)->startOfMonth(), today());
        $from = $from->copy()->startOfMonth();
        $start = $from->toDateString();
        $last = $to->toDateString();
        $base = fn () => Customer::where($this->customerFilter($p))->where('status', '!=', 'hotspot');
        $joinDate = 'COALESCE(connection_date, DATE(created_at))';

        // সময়কালের শুরুতে যারা চালু ছিল
        $running = $base()->whereRaw("{$joinDate} < ?", [$start])
            ->where(fn ($q) => $q->whereNull('left_at')->orWhere('left_at', '>=', $start))
            ->count();

        $byMonth = fn (Collection $dates) => $dates->map(fn ($d) => substr((string) $d, 0, 7))->countBy();
        $joined = $byMonth($base()->whereRaw("{$joinDate} >= ? AND {$joinDate} <= ?", [$start, $last])
            ->selectRaw("{$joinDate} AS d")->pluck('d'));
        $leavers = $base()->where('status', 'left')->whereBetween('left_at', [$start, $last])
            ->selectRaw("left_at AS d, {$joinDate} AS joined_on")->get();
        $gone = $byMonth($leavers->pluck('d'));

        $rows = collect();
        for ($m = $from->copy(); $m->lte($to); $m->addMonth()) {
            $key = $m->format('Y-m');
            $new = (int) ($joined[$key] ?? 0);
            $left = (int) ($gone[$key] ?? 0);
            $rows->push([
                'month' => $key,
                'start' => $running,
                'new' => $new,
                'left' => $left,
                'end' => $running + $new - $left,
                'churn_pct' => $running > 0 ? round($left / $running * 100, 2) : 0.0,
                'growth_pct' => $running > 0 ? round(($new - $left) / $running * 100, 2) : 0.0,
            ]);
            $running = $running + $new - $left;
        }

        // যারা ছেড়ে গেছে তারা গড়ে কত মাস ছিল
        $months = $leavers->filter(fn ($c) => $c->joined_on)
            ->map(fn ($c) => Carbon::parse($c->joined_on)->diffInDays(Carbon::parse($c->d)) / 30.44);

        return [
            'columns' => [$this->col('month', 'মাস'), $this->col('start', 'মাসের শুরুতে', 'number'), $this->col('new', 'নতুন', 'number'),
                $this->col('left', 'ছেড়ে গেছে', 'number'), $this->col('end', 'মাসের শেষে', 'number'),
                $this->col('churn_pct', 'ছেড়ে যাওয়ার হার (%)', 'number'), $this->col('growth_pct', 'বৃদ্ধির হার (%)', 'number')],
            'rows' => $rows->all(),
            'totals' => $this->sums($rows, ['new', 'left']),
            'summary' => [
                $this->stat('new', 'নতুন কাস্টমার', (int) $rows->sum('new'), 'number'),
                $this->stat('left', 'বন্ধ হয়েছে', (int) $rows->sum('left'), 'number'),
                $this->stat('net', 'নিট বৃদ্ধি', (int) ($rows->sum('new') - $rows->sum('left')), 'number'),
                $this->stat('avg_churn', 'গড়ে প্রতি মাসে কত শতাংশ ছেড়ে যায়', $rows->count() ? round($rows->avg('churn_pct'), 2) : 0, 'number'),
                $this->stat('avg_life', 'যারা ছেড়ে গেছে, গড়ে কত মাস ছিল', $months->count() ? round($months->avg(), 1) : 0, 'number'),
            ],
            'period' => $this->periodOut($from, $to),
        ];
    }

    /** সময়কালে কোন কানেকশন কত ডাটা টেনেছে, প্যাকেজের এফইউপি সীমার কত শতাংশ */
    private function usage(array $p): array
    {
        [$from, $to] = $this->period($p);
        $gb = fn ($bytes) => round(((float) $bytes) / 1073741824, 2);
        $totals = DB::table('service_usage_daily')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('customer_service_id, SUM(bytes_down) AS down, SUM(bytes_up) AS up, COUNT(*) AS days')
            ->groupBy('customer_service_id')->get()->keyBy('customer_service_id');

        $services = $totals->isEmpty() ? collect() : CustomerService::with(['customer:id,code,name,mobile,zone_id,area_id',
            'customer.area:id,name', 'customer.zone:id,name', 'package:id,name,data_limit_mb'])
            ->whereIn('id', $totals->keys()->all())
            ->when($p['package_id'] ?? null, fn ($q, $id) => $q->where('package_id', $id))
            ->whereHas('customer', $this->customerFilter($p))
            ->get();

        $rows = $services->map(function (CustomerService $s) use ($totals, $gb) {
            $u = $totals[$s->id];
            $total = $gb((float) $u->down + (float) $u->up);
            $limit = ($s->package?->data_limit_mb ?? 0) > 0 ? round($s->package->data_limit_mb / 1024, 2) : null;

            return $this->customerCells($s->customer, $s->customer_id) + [
                'package' => $s->package?->name, 'username' => $s->username,
                'down_gb' => $gb($u->down), 'up_gb' => $gb($u->up), 'total_gb' => $total,
                'days' => (int) $u->days, 'limit_gb' => $limit,
                'used_pct' => $limit ? round($total / $limit * 100, 1) : null,
            ];
        })->sortByDesc('total_gb')->values();

        $over = $rows->filter(fn ($r) => ($r['used_pct'] ?? 0) >= 100)->count();

        return [
            'columns' => [...$this->customerColumns(), $this->col('package', 'প্যাকেজ'), $this->col('username', 'ইউজারনেম'),
                $this->col('down_gb', 'ডাউনলোড (জিবি)', 'number'), $this->col('up_gb', 'আপলোড (জিবি)', 'number'),
                $this->col('total_gb', 'মোট (জিবি)', 'number'), $this->col('days', 'দিন', 'number'),
                $this->col('limit_gb', 'এফইউপি সীমা (জিবি)', 'number'), $this->col('used_pct', 'সীমার কত শতাংশ', 'number')],
            'rows' => $rows->all(),
            'totals' => $this->sums($rows, ['down_gb', 'up_gb', 'total_gb']),
            'summary' => [
                $this->stat('connections', 'কানেকশন', $rows->count(), 'number'),
                $this->stat('data_gb', 'মোট ডাটা (জিবি)', $rows->sum('total_gb'), 'number'),
                $this->stat('avg_gb', 'কানেকশন প্রতি গড় (জিবি)', $rows->count() ? round($rows->sum('total_gb') / $rows->count(), 2) : 0, 'number'),
                $this->stat('over_limit', 'সীমা ছাড়িয়েছে', $over, 'number'),
            ],
            'period' => $this->periodOut($from, $to),
        ];
    }

    private function customerFilter(array $p): Closure
    {
        return function (Builder $q) use ($p) {
            $model = $q->getModel();
            foreach (['branch_id', 'zone_id', 'reseller_id'] as $column) {
                $q->when($p[$column] ?? null, fn ($w, $v) => $w->where($model->qualifyColumn($column), $v));
            }
            $q->when($p['area_id'] ?? null, fn ($w, $id) => $w->whereIn($model->qualifyColumn('area_id'),
                Area::query()->select('id')->where('id', $id)->orWhere('parent_id', $id)));
            $q->when($p['package_id'] ?? null, fn ($w, $id) => $w->whereHas('services', fn ($s) => $s->where('package_id', $id)));

            return $q;
        };
    }

    private function filtersCustomers(array $p): bool
    {
        return (bool) array_filter(array_intersect_key($p, array_flip(['branch_id', 'zone_id', 'area_id', 'reseller_id', 'package_id'])));
    }

    /** বিল কোন মাসের: মেয়াদ শুরুর দিন, হাতে তৈরি বিল হলে তৈরির দিন */
    private function invoicePeriod(Carbon $from, Carbon $to): Closure
    {
        return fn (Builder $q) => $q->whereRaw('COALESCE(period_start, DATE(created_at)) >= ? AND COALESCE(period_start, DATE(created_at)) < ?',
            [$from->toDateString(), $to->copy()->addDay()->toDateString()]);
    }

    /** @return Collection<int, float> customer_id => বিল */
    private function billedByCustomer(array $p, Carbon $from, Carbon $to): Collection
    {
        return Invoice::where('status', '!=', 'cancelled')->where($this->invoicePeriod($from, $to))
            ->whereHas('customer', $this->customerFilter($p))
            ->selectRaw('customer_id, SUM(total) AS total')->groupBy('customer_id')->pluck('total', 'customer_id')->map(fn ($v) => (float) $v);
    }

    /** @return Collection<int, float> customer_id => জমা */
    private function paidByCustomer(array $p, Carbon $from, Carbon $to): Collection
    {
        return Payment::where('status', 'verified')->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->whereHas('customer', $this->customerFilter($p))
            ->selectRaw('customer_id, SUM(amount) AS amount')->groupBy('customer_id')->pluck('amount', 'customer_id')->map(fn ($v) => (float) $v);
    }

    /** @return Collection<int, Customer> */
    private function loadCustomers(Collection $ids): Collection
    {
        return $ids->unique()->chunk(1000)->flatMap(fn ($chunk) => Customer::with(['area:id,name', 'zone:id,name'])
            ->whereIn('id', $chunk->values()->all())->get(['id', 'code', 'name', 'mobile', 'zone_id', 'area_id']))->keyBy('id');
    }

    private function customerColumns(): array
    {
        return [$this->col('code', 'আইডি'), $this->col('name', 'কাস্টমার', 'customer'), $this->col('mobile', 'মোবাইল'), $this->col('area', 'এলাকা')];
    }

    private function customerCells(?Customer $c, ?int $id): array
    {
        return [
            'customer_id' => $id,
            'code' => $c?->code,
            'name' => $c?->name ?? '—',
            'mobile' => $c?->mobile,
            'area' => $c?->area?->name ?? $c?->zone?->name,
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function period(array $p, ?Carbon $from = null, ?Carbon $to = null): array
    {
        return [
            isset($p['from']) ? Carbon::parse($p['from'])->startOfDay() : ($from ?? now()->startOfMonth()),
            isset($p['to']) ? Carbon::parse($p['to'])->startOfDay() : ($to ?? today()),
        ];
    }

    private function periodOut(Carbon $from, Carbon $to): array
    {
        return ['from' => $from->toDateString(), 'to' => $to->toDateString()];
    }

    private function col(string $key, string $label, string $type = 'text'): array
    {
        return compact('key', 'label', 'type');
    }

    private function stat(string $key, string $label, int|float $value, string $type): array
    {
        return compact('key', 'label', 'value', 'type');
    }

    private function sums(Collection $rows, array $keys): array
    {
        return collect($keys)->mapWithKeys(fn ($k) => [$k => is_float($rows->first()[$k] ?? 0) ? $this->money($rows->sum($k)) : $rows->sum($k)])->all();
    }

    private function money(mixed $value): float
    {
        return round((float) $value, 2);
    }
}
