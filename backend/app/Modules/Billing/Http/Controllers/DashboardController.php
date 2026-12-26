<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Field\Models\ConnectionRequest;
use App\Modules\Field\Models\Outage;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Network\Models\Router;
use App\Modules\Olt\Http\Controllers\OnuController;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Support\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Studio ড্যাশবোর্ড। যেটার অনুমতি নেই সেটা null। সব কাস্টমার/বিল/পেমেন্ট BranchScope দিয়ে
 * ইউজারের ব্রাঞ্চ, রিসেলার ও জোন/এলাকার সীমায় আটকানো থাকে।
 */
class DashboardController extends Controller
{
    use ApiResponse;

    /** এর বেশি দিন পুরোনো খোলা বিল থাকলে "পুরোনো বকেয়া" */
    private const OLD_DUE_DAYS = 60;

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $money = $user->can('billing.view');
        $data = ['customers' => null, 'billing' => null, 'areas' => null, 'resellers' => null, 'expiring' => null, 'recent_payments' => null,
            'tickets' => null, 'network' => null, 'onu' => null, 'attention' => []];

        if ($user->can('customers.view')) {
            $data['customers'] = $this->customers();
            $data['expiring'] = $this->expiring();
            $data['areas'] = $this->areas($money);
            $data['attention'] = $this->attention($user);
        }
        if ($money) {
            $data['billing'] = $this->billing();
            $data['recent_payments'] = Payment::with(['customer:id,code,name', 'collector:id,name'])->where('status', 'verified')
                ->latest('paid_at')->latest('id')->limit(8)->get()
                ->map(fn (Payment $p) => [
                    'id' => $p->id, 'receipt_no' => $p->receipt_no, 'amount' => $p->amount, 'method' => $p->method,
                    'paid_at' => $p->paid_at->toIso8601String(),
                    'customer' => $p->customer?->only(['id', 'code', 'name']), 'collector' => $p->collector?->name,
                ]);
        }
        if ($user->can('resellers.view') && $user->can('customers.view')) {
            $data['resellers'] = $this->resellers($user, $money);
        }
        if ($user->can('network.view') && Router::where('is_active', true)->exists()) {
            $data['network'] = $this->network();
            if ($data['network']['down']) {
                $data['attention'][] = ['key' => 'routers_down', 'count' => count($data['network']['down']), 'to' => '/studio/network/routers'];
            }
            if ($data['network']['failed']) {
                $data['attention'][] = ['key' => 'router_sync_failed', 'count' => $data['network']['failed'], 'to' => '/studio/network/services?tab=sync'];
            }
        }
        if ($user->can('network.view') && ($devices = NetworkDevice::where('is_active', true)->get(['id', 'type', 'status']))->isNotEmpty()) {
            $data['onu'] = $devices->contains('type', 'olt') ? OnuController::counts() : null;
            $data['attention'] = [...$data['attention'], ...array_values(array_filter([
                ['key' => 'olts_down', 'count' => $devices->where('type', 'olt')->where('status', 'offline')->count(), 'to' => '/studio/network/olt'],
                ['key' => 'switches_down', 'count' => $devices->where('type', '!=', 'olt')->where('status', 'offline')->count(), 'to' => '/studio/network/switches'],
                ['key' => 'onu_los', 'count' => $data['onu']['los'] ?? 0, 'to' => '/studio/network/olt?tab=onus&state=los'],
                ['key' => 'onu_bad_signal', 'count' => $data['onu']['bad'] ?? 0, 'to' => '/studio/network/olt?tab=onus&level=bad'],
            ], fn ($i) => $i['count'] > 0))];
        }
        if ($user->can('field.view')) {
            $orders = fn () => WorkOrder::whereIn('status', WorkOrder::ACTIVE);
            $data['attention'] = [...$data['attention'], ...array_values(array_filter([
                ['key' => 'requests_new', 'count' => ConnectionRequest::where('status', 'new')->count(), 'to' => '/studio/connection-requests?status=new'],
                ['key' => 'requests_surveyed', 'count' => ConnectionRequest::where('status', 'survey')->whereNotNull('survey')->count(), 'to' => '/studio/connection-requests?status=surveyed'],
                ['key' => 'orders_overdue', 'count' => $orders()->where('scheduled_at', '<', now())->count(), 'to' => '/studio/support/work-orders?view=overdue'],
                ['key' => 'orders_unassigned', 'count' => $orders()->whereNull('assigned_to')->count(), 'to' => '/studio/support/work-orders?view=unassigned'],
            ], fn ($i) => $i['count'] > 0))];
        }
        if ($user->can('outages.view') && ($open = Outage::open()->visible($user)->count())) {
            $data['attention'][] = ['key' => 'outages_open', 'count' => $open, 'to' => '/studio/support/outages'];
        }
        if ($user->can('tickets.view')) {
            $data['tickets'] = $this->tickets();
            $data['attention'] = [...$data['attention'], ...array_values(array_filter([
                ['key' => 'tickets_overdue', 'count' => $data['tickets']['overdue'], 'to' => '/studio/support/tickets?overdue=1'],
                ['key' => 'tickets_unassigned', 'count' => $data['tickets']['unassigned'], 'to' => '/studio/support/tickets?assigned=none'],
            ], fn ($i) => $i['count'] > 0))];
        }

        return $this->ok($data);
    }

    /** কে এখন লাইনে, আর কোন রাউটার বন্ধ */
    private function network(): array
    {
        $routers = Router::where('is_active', true)->get(['id', 'name', 'status']);
        $linked = fn () => CustomerService::whereNotNull('router_id')->where('status', 'active');

        return [
            'online' => $linked()->where('is_online', true)->count(), 'offline' => $linked()->where('is_online', false)->count(),
            'routers' => $routers->count(), 'down' => $routers->where('status', 'offline')->pluck('name')->values()->all(),
            'failed' => CustomerService::where('sync_status', 'failed')->count(),
        ];
    }

    private function customers(): array
    {
        return [
            'by_status' => Customer::selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status'),
            'new_this_month' => Customer::where('connection_date', '>=', now()->startOfMonth()->toDateString())->whereNotIn('status', Customer::NOT_MONTHLY)->count(),
            'left_this_month' => Customer::where('status', 'left')->where('left_at', '>=', now()->startOfMonth()->toDateString())->count(),
            'expiring_3_days' => CustomerService::where('status', 'active')->whereBetween('expiry_at', [now(), now()->addDays(3)->endOfDay()])->count(),
            'kyc_pending' => Customer::where('kyc_status', 'pending')->whereNotIn('status', Customer::NOT_MONTHLY)->count(),
        ];
    }

    private function billing(): array
    {
        $paid = fn ($from) => round((float) Payment::where('status', 'verified')->where('paid_at', '>=', $from)->sum('amount'), 2);
        $months = Payment::where('status', 'verified')->where('paid_at', '>=', now()->startOfMonth()->subMonths(5))
            ->get(['paid_at', 'amount'])->groupBy(fn ($p) => $p->paid_at->format('Y-m'))->map(fn ($g) => round($g->sum('amount'), 2));
        // এই মাসের বিল: মেয়াদ এই মাসে শুরু, হাতে তৈরি বিল হলে তৈরির দিন
        $start = now()->startOfMonth()->toDateString();
        $next = now()->startOfMonth()->addMonth()->toDateString();
        $thisMonth = fn () => Invoice::whereRaw('COALESCE(period_start, DATE(created_at)) >= ? AND COALESCE(period_start, DATE(created_at)) < ?', [$start, $next]);
        $statuses = $thisMonth()->selectRaw('status, COUNT(*) AS n, SUM(total) AS total')->groupBy('status')->get()
            ->mapWithKeys(fn ($r) => [$r->status => ['count' => (int) $r->n, 'total' => round((float) $r->total, 2)]]);
        $billed = $thisMonth()->where('status', '!=', 'cancelled');

        return [
            'today' => $paid(today()),
            'month' => $paid(now()->startOfMonth()),
            'due' => round((float) Customer::where('balance', '>', 0)->sum('balance'), 2),
            'due_customers' => Customer::where('balance', '>', 0)->count(),
            'advance' => round(-(float) Customer::where('balance', '<', 0)->sum('balance'), 2),
            'month_billed' => round((float) (clone $billed)->sum('total'), 2),
            'month_billed_paid' => round((float) (clone $billed)->sum('paid'), 2),
            'invoice_status' => $statuses,
            'by_method' => Payment::where('status', 'verified')->where('paid_at', '>=', now()->startOfMonth())
                ->selectRaw('method, SUM(amount) AS amount, COUNT(*) AS n')->groupBy('method')->get()
                ->map(fn ($r) => ['method' => $r->method, 'amount' => round((float) $r->amount, 2), 'count' => (int) $r->n])->sortByDesc('amount')->values(),
            'months' => collect(range(5, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'))
                ->map(fn ($m) => ['month' => $m, 'amount' => $months[$m] ?? 0]),
        ];
    }

    /** আগামী ৭ দিনে যাদের মেয়াদ শেষ */
    private function expiring()
    {
        return CustomerService::with(['customer:id,code,name,mobile', 'package:id,name'])
            ->where('status', 'active')->whereBetween('expiry_at', [now(), now()->addDays(7)->endOfDay()])
            ->whereHas('customer', fn ($q) => $q->whereNotIn('status', ['free', 'left']))
            ->orderBy('expiry_at')->limit(8)->get()
            ->map(fn (CustomerService $s) => [
                'id' => $s->id, 'customer' => $s->customer?->only(['id', 'code', 'name', 'mobile']),
                'package' => $s->package?->name, 'expiry_at' => $s->expiry_at->toIso8601String(),
            ]);
    }

    /** এলাকাভিত্তিক অবস্থা: বেশি বকেয়া/স্থগিত আগে */
    private function areas(bool $money): array
    {
        $rows = Customer::whereNotIn('status', Customer::NOT_MONTHLY)
            ->selectRaw("area_id, COUNT(*) AS total, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active,
                SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) AS suspended, SUM(CASE WHEN balance > 0 THEN balance ELSE 0 END) AS due")
            ->groupBy('area_id')->get();
        $names = Area::whereIn('id', $rows->pluck('area_id')->filter())->pluck('name', 'id');

        $list = $rows->map(fn ($r) => [
            'area_id' => $r->area_id,
            'name' => $r->area_id ? ($names[$r->area_id] ?? '—') : null,
            'total' => (int) $r->total,
            'active' => (int) $r->active,
            'suspended' => (int) $r->suspended,
            'due' => $money ? round((float) $r->due, 2) : null,
        ])->sortByDesc(fn ($a) => [$a['due'] ?? 0, $a['suspended']])->values();

        return ['count' => $list->count(), 'items' => $list->take(8)->values()];
    }

    private function resellers(User $user, bool $money): array
    {
        $stats = Customer::whereNotNull('reseller_id')->where('status', '!=', 'left')
            ->selectRaw("reseller_id, COUNT(*) AS customers, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active")
            ->groupBy('reseller_id')->get()->keyBy('reseller_id');
        $resellers = Reseller::when($user->branch_id, fn ($q, $b) => $q->where('branch_id', $b))
            // জোন/এলাকায় সীমিত ইউজার শুধু নিজের সীমার কাস্টমার আছে এমন রিসেলার দেখে
            ->when($user->locationScope(), fn ($q) => $q->whereIn('id', $stats->keys()))
            ->get(['id', 'name', 'balance', 'credit_limit', 'status']);

        return [
            'count' => $resellers->count(),
            'active' => $resellers->where('status', 'active')->count(),
            'customers' => (int) $stats->sum('customers'),
            'balance' => $money ? round((float) $resellers->sum('balance'), 2) : null,
            'low_balance' => $money ? $resellers->where('status', 'active')->filter(fn ($r) => (float) $r->balance <= 0)->count() : null,
            'top' => $resellers->map(fn (Reseller $r) => [
                'id' => $r->id, 'name' => $r->name, 'status' => $r->status,
                'customers' => (int) ($stats[$r->id]->customers ?? 0), 'active' => (int) ($stats[$r->id]->active ?? 0),
                'balance' => $money ? (float) $r->balance : null,
            ])->sortByDesc('customers')->take(5)->values(),
        ];
    }

    /** টিকেট: কাজ বাকি, কাউকে দেওয়া হয়নি, সময় পার, আজ সমাধান */
    private function tickets(): array
    {
        $active = fn () => Ticket::whereIn('status', Ticket::ACTIVE);

        return [
            'active' => $active()->count(),
            'unassigned' => $active()->whereNull('assigned_to')->count(),
            'overdue' => $active()->where('sla_due_at', '<', now())->count(),
            'resolved_today' => Ticket::where('resolved_at', '>=', today())->count(),
        ];
    }

    /** যেসব কাজে মনোযোগ দরকার (শূন্য হলে বাদ) */
    private function attention(User $user): array
    {
        $items = [
            ['key' => 'pending', 'count' => Customer::where('status', 'pending')->count(), 'to' => '/studio/customers?status=pending'],
            ['key' => 'suspended_due', 'count' => CustomerService::where('status', 'suspended')->where('suspend_reason', 'due')->count(),
                'to' => '/studio/customers?status=suspended'],
        ];
        if ($user->can('kyc.view')) {
            $items[] = ['key' => 'kyc_pending', 'count' => Customer::where('kyc_status', 'pending')->whereNotIn('status', Customer::NOT_MONTHLY)->count(),
                'to' => '/studio/customers/kyc'];
        }
        if ($user->can('billing.view')) {
            $items[] = ['key' => 'old_due', 'days' => self::OLD_DUE_DAYS, 'to' => '/studio/billing/dues',
                'count' => Customer::whereHas('invoices', fn (Builder $q) => $q->whereIn('status', Invoice::OPEN)
                    ->where('due_date', '<', today()->subDays(self::OLD_DUE_DAYS)->toDateString()))->count()];
        }

        return array_values(array_filter($items, fn ($i) => $i['count'] > 0));
    }
}
