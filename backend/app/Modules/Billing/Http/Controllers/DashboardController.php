<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Studio ড্যাশবোর্ডের সংখ্যা; যেটার অনুমতি নেই সেটা null */
class DashboardController extends Controller
{
    use ApiResponse;

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = ['customers' => null, 'billing' => null];

        if ($user->can('customers.view')) {
            $data['customers'] = [
                'by_status' => Customer::selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status'),
                'new_this_month' => Customer::where('connection_date', '>=', now()->startOfMonth())->where('status', '!=', 'left')->count(),
                'expiring_3_days' => CustomerService::where('status', 'active')->whereBetween('expiry_at', [now(), now()->addDays(3)->endOfDay()])->count(),
            ];
        }
        if ($user->can('billing.view')) {
            $paid = fn ($from) => round((float) Payment::where('status', 'verified')->where('paid_at', '>=', $from)->sum('amount'), 2);
            $months = Payment::where('status', 'verified')->where('paid_at', '>=', now()->startOfMonth()->subMonths(5))
                ->get(['paid_at', 'amount'])->groupBy(fn ($p) => $p->paid_at->format('Y-m'))->map(fn ($g) => round($g->sum('amount'), 2));
            $data['billing'] = [
                'today' => $paid(today()),
                'month' => $paid(now()->startOfMonth()),
                'due' => round((float) Customer::where('balance', '>', 0)->sum('balance'), 2),
                'due_customers' => Customer::where('balance', '>', 0)->count(),
                'months' => collect(range(5, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'))
                    ->map(fn ($m) => ['month' => $m, 'amount' => $months[$m] ?? 0]),
            ];
        }

        return $this->ok($data);
    }
}
