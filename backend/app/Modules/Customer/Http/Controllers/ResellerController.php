<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Http\Resources\ResellerTransactionResource;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Customer\Services\ResellerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Studio → রিসেলার: ব্যালেন্স ও লেনদেন (অ্যাকাউন্ট তৈরি ও কমিশন ঠিক করা "ইউজার ও রোল" পেজে) */
class ResellerController extends Controller
{
    use ApiResponse;

    public function __construct(private ResellerService $service) {}

    public function index(Request $request): JsonResponse
    {
        $own = $request->user()->branch_id;
        $resellers = Reseller::with('branch')->when($own, fn ($q) => $q->where('branch_id', $own))
            ->withCount(['customers', 'customers as active_count' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('name')->get();

        return $this->ok($resellers->map(fn ($r) => $r->only(['id', 'name', 'mobile', 'commission_type', 'status', 'customers_count', 'active_count']) + [
            'balance' => (float) $r->balance, 'credit_limit' => (float) $r->credit_limit, 'commission_value' => (float) $r->commission_value,
            'branch' => $r->branch?->name,
        ]));
    }

    public function transactions(Request $request, Reseller $reseller): JsonResponse
    {
        $this->authorizeBranch($request, $reseller);

        return $this->paginated($this->service->ledger($request, $reseller)->paginate($this->perPage($request)), ResellerTransactionResource::class);
    }

    public function topUp(Request $request, Reseller $reseller): JsonResponse
    {
        $this->authorizeBranch($request, $reseller);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'method' => ['required', Rule::in(Payment::METHODS)],
            'reference' => ['nullable', 'string', 'max:100', Rule::requiredIf(in_array($request->input('method'), ['bkash', 'nagad'], true)),
                Rule::unique('reseller_transactions')->where('method', $request->input('method')), Rule::unique('payments')->where('method', $request->input('method'))->where('status', 'verified')],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['reference.unique' => 'এই TrxID দিয়ে আগেই টাকা জমা হয়েছে']);
        $this->service->topUp($reseller, round((float) $data['amount'], 2), $data['method'], $data['reference'] ?? null, $data['note'] ?? null);

        return $this->ok(null, 'ব্যালেন্স যোগ হয়েছে');
    }

    public function adjust(Request $request, Reseller $reseller): JsonResponse
    {
        $this->authorizeBranch($request, $reseller);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'between:-99999999,99999999', 'not_in:0'],
            'reason' => ['required', 'string', 'max:200'],
        ]);
        $this->service->adjust($reseller, round((float) $data['amount'], 2), $data['reason']);

        return $this->ok(null, 'ব্যালেন্স ঠিক করা হয়েছে');
    }

    private function authorizeBranch(Request $request, Reseller $reseller): void
    {
        abort_unless($request->user()->seesBranch($reseller->branch_id), 404);
    }
}
