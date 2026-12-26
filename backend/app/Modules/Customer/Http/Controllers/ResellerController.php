<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Services\MoneyRouter;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Http\Resources\ResellerTransactionResource;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Customer\Models\ResellerPackageRate;
use App\Modules\Customer\Services\ResellerService;
use App\Modules\Package\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        return $this->ok($resellers->map(fn ($r) => $r->only(['id', 'user_id', 'name', 'mobile', 'commission_type', 'status', 'customers_count', 'active_count']) + [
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
            'money_account_id' => ['nullable', 'integer'],
        ], ['reference.unique' => 'এই TrxID দিয়ে আগেই টাকা জমা হয়েছে']);
        $account = MoneyRouter::check($data['money_account_id'] ?? null, $request->user());
        $this->service->topUp($reseller, round((float) $data['amount'], 2), $data['method'], $data['reference'] ?? null, $data['note'] ?? null, $account?->id);

        return $this->ok(null, 'ব্যালেন্স যোগ হয়েছে');
    }

    public function adjust(Request $request, Reseller $reseller): JsonResponse
    {
        $this->authorizeBranch($request, $reseller);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'between:-99999999,99999999', 'not_in:0'],
            'reason' => ['required', 'string', 'max:200'],
            'money_account_id' => ['nullable', 'integer'], // টাকা হাতবদল হলে (যেমন রিসেলারকে ফেরত)
        ]);
        $account = MoneyRouter::check($data['money_account_id'] ?? null, $request->user());
        $this->service->adjust($reseller, round((float) $data['amount'], 2), $data['reason'], $account?->id);

        return $this->ok(null, 'ব্যালেন্স ঠিক করা হয়েছে');
    }

    /** প্যাকেজভিত্তিক দাম: রেট থাকলে রিসেলার সেটাই দেয়, না থাকলে কমিশন (ResellerService::commission) */
    public function rates(Request $request, Reseller $reseller): JsonResponse
    {
        $this->authorizeBranch($request, $reseller);
        $rates = $reseller->rates()->pluck('rate', 'package_id');

        return $this->ok(Package::where('validity_unit', '!=', 'hour')
            ->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $rates->keys()))
            ->orderBy('price')->get(['id', 'name', 'connection_type', 'price', 'status'])
            ->map(fn (Package $p) => $p->only(['id', 'name', 'connection_type', 'status']) + [
                'price' => (float) $p->price, 'rate' => isset($rates[$p->id]) ? (float) $rates[$p->id] : null,
            ]));
    }

    public function updateRates(Request $request, Reseller $reseller): JsonResponse
    {
        $this->authorizeBranch($request, $reseller);
        $data = $request->validate([
            'rates' => ['present', 'array', 'max:500'],
            'rates.*.package_id' => ['required', 'integer', 'distinct', 'exists:packages,id'],
            'rates.*.rate' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);
        $old = $reseller->rates()->pluck('rate', 'package_id')->map(fn ($r) => (float) $r)->all();
        $new = collect($data['rates'])->filter(fn ($r) => $r['rate'] !== null && $r['rate'] !== '')
            ->mapWithKeys(fn ($r) => [(int) $r['package_id'] => round((float) $r['rate'], 2)])->all();

        DB::transaction(function () use ($reseller, $new) {
            $reseller->rates()->whereNotIn('package_id', array_keys($new))->delete();
            foreach ($new as $package => $rate) {
                ResellerPackageRate::updateOrCreate(['reseller_id' => $reseller->id, 'package_id' => $package], ['rate' => $rate]);
            }
        });
        ksort($old);
        ksort($new);
        if ($old !== $new) {
            AuditLogger::log('reseller_rates_updated', $reseller, ['rates' => $old], ['rates' => $new]);
        }

        return $this->ok(null, 'প্যাকেজ রেট সংরক্ষণ হয়েছে');
    }

    private function authorizeBranch(Request $request, Reseller $reseller): void
    {
        abort_unless($request->user()->seesBranch($reseller->branch_id), 404);
    }
}
