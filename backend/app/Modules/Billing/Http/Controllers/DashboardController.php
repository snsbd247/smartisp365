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
use App\Modules\Notification\Services\SmsSettings;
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
            'tickets' => null, 'network' => null, 'onu' => null, 'olts' => null, 'sms_live' => null, 'attention' => []];

        if ($user->can('customers.view')) {
            $data['customers'] = $this->customers();
            $data['expiring'] = $this->expiring();
            $data['areas'] = $this->areas($money);
            $data['attention'] = $this->attention($user);
        }
        if ($money) {
            $data['billing'] = $this->billing();
            $data['recent_payments'] = Payment::with(['customer:id,code,name', 'collector:id,name'])->where('status', 'verified')
                ->latest('paid_at')->latest('id')->limit(5)->get()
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
            $olts = $devices->where('type', 'olt');
            $data['onu'] = $olts->isNotEmpty() ? OnuController::counts() : null;
            $data['olts'] = $olts->isNotEmpty() ? ['total' => $olts->count(), 'down' => $olts->where('status', 'offline')->count()] : null;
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

        if ($user->can('sms.view')) {
            $data['sms_live'] = SmsSettings::live();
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
            'expiring_7_days' => $this->expiringSoon()->count(),
            'kyc_pending' => Customer::where('kyc_status', 'pending')->whereNotIn('status', Customer::NOT_MONTHLY)->count(),
        ];
    }

    private function billing(): array
    {
        $paid = fn ($from) => round((float) Payment::where('status', 'verified')->where('paid_at', '>=', $from)->sum('amount'), 2);
        // দিনে দিনে যোগ করে আনা, হাজার হাজার পেমেন্ট একটা একটা করে না
        $months = Payment::where('status', 'verified')->where('paid_at', '>=', now()->startOfMonth()->subMonths(5))
            ->selectRaw('DATE(paid_at) AS day, SUM(amount) AS amount')->groupByRaw('DATE(paid_at)')->toBase()->get()
            ->groupBy(fn ($r) => substr((string) $r->day, 0, 7))->map(fn ($g) => round((float) $g->sum('amount'), 2));
        $statuses = $this->monthInvoices()->selectRaw('status, COUNT(*) AS n, SUM(total) AS total')->groupBy('status')->get()
            ->mapWithKeys(fn ($r) => [$r->status => ['count' => (int) $r->n, 'total' => round((float) $r->total, 2)]]);
        $billed = $this->monthInvoices()->where('status', '!=', 'cancelled');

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

    private function expiringSoon(): Builder
    {
        return CustomerService::where('status', 'active')->whereBetween('expiry_at', [now(), now()->addDays(7)->endOfDay()])
            ->whereHas('customer', fn ($q) => $q->whereNotIn('status', ['free', 'left']));
    }

    /** আগামী ৭ দিনে যাদের মেয়াদ শেষ: সবচেয়ে কাছের ৫ জন (মোট কতজন তা customers.expiring_7_days এ) */
    private function expiring()
    {
        return $this->expiringSoon()->with(['customer:id,code,name,mobile,area_id', 'customer.area:id,name', 'package:id,name'])
            ->orderBy('expiry_at')->limit(5)->get()
            ->map(fn (CustomerService $s) => [
                'id' => $s->id, 'customer' => $s->customer?->only(['id', 'code', 'name', 'mobile']), 'area' => $s->customer?->area?->name,
                'package' => $s->package?->name, 'expiry_at' => $s->expiry_at->toIso8601String(),
            ]);
    }

    /** সবচেয়ে বেশি কাস্টমারের ৫টা এলাকা; online = রাউটারে যুক্ত এমন কতজন এখন লাইনে (linked এর মধ্যে) */
    private function areas(bool $money): array
    {
        $rows = Customer::whereNotIn('status', Customer::NOT_MONTHLY)
            ->selectRaw("area_id, COUNT(*) AS total, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active,
                SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) AS suspended, SUM(CASE WHEN balance > 0 THEN balance ELSE 0 END) AS due")
            ->groupBy('area_id')->get();
        $rows = $rows->sortByDesc('total')->values();
        $count = $rows->count();
        $rows = $rows->take(5);
        $names = Area::whereIn('id', $rows->pluck('area_id')->filter())->pluck('name', 'id');
        $online = CustomerService::whereNotNull('router_id')->where('customer_services.status', 'active')
            ->join('customers', 'customers.id', '=', 'customer_services.customer_id')->whereNull('customers.deleted_at')->whereNotIn('customers.status', Customer::NOT_MONTHLY)
            ->selectRaw('customers.area_id, COUNT(*) AS linked, SUM(CASE WHEN customer_services.is_online = 1 THEN 1 ELSE 0 END) AS online')
            ->groupBy('customers.area_id')->get()->keyBy(fn ($r) => (int) $r->area_id);

        $list = $rows->map(fn ($r) => [
            'area_id' => $r->area_id,
            'name' => $r->area_id ? ($names[$r->area_id] ?? '—') : null,
            'total' => (int) $r->total,
            'active' => (int) $r->active,
            'suspended' => (int) $r->suspended,
            'linked' => (int) ($online[(int) $r->area_id]->linked ?? 0),
            'online' => (int) ($online[(int) $r->area_id]->online ?? 0),
            'due' => $money ? round((float) $r->due, 2) : null,
        ]);

        return ['count' => $count, 'items' => $list->values()];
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
            'month' => $money ? $this->resellerMonth() : null,
            'balance' => $money ? round((float) $resellers->sum('balance'), 2) : null,
            'low_balance' => $money ? $resellers->where('status', 'active')->filter(fn ($r) => (float) $r->balance <= 0)->count() : null,
        ];
    }

    /** রিসেলারদের কাস্টমারের এই মাসের বিল ও আদায় */
    private function resellerMonth(): array
    {
        $row = $this->monthInvoices()->where('status', '!=', 'cancelled')->whereIn('customer_id', Customer::whereNotNull('reseller_id')->select('id'))
            ->selectRaw('SUM(total) AS billed, SUM(paid) AS paid')->toBase()->first();

        return ['billed' => round((float) $row->billed, 2), 'paid' => round((float) $row->paid, 2)];
    }

    /** এই মাসের বিল: মেয়াদ এই মাসে শুরু, হাতে তৈরি বিল হলে তৈরির দিন */
    private function monthInvoices(): Builder
    {
        return Invoice::whereRaw('COALESCE(period_start, DATE(created_at)) >= ? AND COALESCE(period_start, DATE(created_at)) < ?',
            [now()->startOfMonth()->toDateString(), now()->startOfMonth()->addMonth()->toDateString()]);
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
