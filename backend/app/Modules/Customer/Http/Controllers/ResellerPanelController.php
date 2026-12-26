<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Http\Resources\InvoiceResource;
use App\Modules\Billing\Http\Resources\PaymentResource;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Http\Resources\CustomerListResource;
use App\Modules\Customer\Http\Resources\CustomerResource;
use App\Modules\Customer\Http\Resources\ResellerTransactionResource;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Customer\Models\ResellerTransaction;
use App\Modules\Customer\Services\CustomerQuery;
use App\Modules\Customer\Services\CustomerRegistrar;
use App\Modules\Customer\Services\ResellerService;
use App\Modules\Customer\Support\CustomerForm;
use App\Modules\Customer\Support\CustomerLogin;
use App\Modules\Customer\Support\ServiceForm;
use App\Modules\Package\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** /reseller প্যানেল। কাস্টমার, বিল ও পেমেন্ট BranchScope নিজেই শুধু এই রিসেলারের গুলোতে আটকে রাখে। */
class ResellerPanelController extends Controller
{
    use ApiResponse;

    /** দাম, ছাড়, কোড, মেয়াদ: এগুলো অফিস ঠিক করে */
    private const OFFICE_ONLY = ['code', 'reseller_id', 'notes', 'referrer', 'monthly_fee', 'discount', 'billing_day', 'grace_days'];

    public function __construct(private ResellerService $service, private BillingService $billing) {}

    public function dashboard(Request $request): JsonResponse
    {
        $reseller = $this->reseller($request);
        $month = ResellerTransaction::where('reseller_id', $reseller->id)->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('type, SUM(debit) AS debit, SUM(credit) AS credit')->groupBy('type')->get()->keyBy('type');

        return $this->ok([
            'balance' => (float) $reseller->balance,
            'credit_limit' => (float) $reseller->credit_limit,
            'by_status' => Customer::selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status'),
            'due' => round((float) Customer::where('balance', '>', 0)->sum('balance'), 2),
            'expiring_3_days' => CustomerService::where('status', 'active')->whereBetween('expiry_at', [now(), now()->addDays(3)->endOfDay()])->count(),
            'month_recharge' => round((float) ($month['recharge']->debit ?? 0) - (float) ($month['refund']->credit ?? 0), 2),
            'month_commission' => round((float) ($month['commission']->credit ?? 0) - (float) ($month['commission']->debit ?? 0), 2),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $reseller = $this->reseller($request);
        $branch = $reseller->branch_id;
        $rates = $reseller->rates()->pluck('rate', 'package_id')->map(fn ($r) => (float) $r);

        return $this->ok([
            'all_branches' => $branch === null,
            'branches' => Branch::when($branch, fn ($q) => $q->whereKey($branch))->where('status', 'active')->orderBy('name')->get(['id', 'name', 'status']),
            'zones' => Zone::when($branch, fn ($q) => $q->where('branch_id', $branch))->orderBy('name')->get(['id', 'branch_id', 'name', 'status']),
            'areas' => Area::when($branch, fn ($q) => $q->whereHas('zone', fn ($z) => $z->where('branch_id', $branch)))->orderBy('name')->get(['id', 'zone_id', 'parent_id', 'name', 'status']),
            // rate = রিসেলারের নিজের খরচ (ঠিক করা থাকলে); না থাকলে কমিশন
            'packages' => Package::where('status', 'active')->where('validity_unit', '!=', 'hour')->orderBy('price')
                ->get(['id', 'name', 'connection_type', 'price', 'validity', 'validity_unit', 'status'])
                ->each(fn (Package $p) => $p->setAttribute('rate', $rates[$p->id] ?? null)),
        ]);
    }

    public function customers(Request $request, CustomerQuery $query): JsonResponse
    {
        return $this->paginated($query->build($request)->with(['area', 'zone', 'branch', 'services.package', 'reseller'])->paginate($this->perPage($request)), CustomerListResource::class);
    }

    public function customer(Request $request, Customer $customer): JsonResponse
    {
        $reseller = $this->reseller($request);
        $customer->load(['branch', 'zone', 'area.parent', 'reseller', 'services.package', 'documents']);
        $open = Invoice::where('customer_id', $customer->id)->whereIn('status', Invoice::OPEN)->orderBy('due_date')->orderBy('id')->get();

        return $this->ok((new CustomerResource($customer))->resolve($request) + [
            'open_invoices' => $open->map(fn ($invoice) => (new InvoiceResource($invoice))->resolve($request) + ['commission' => $this->service->commission($reseller, $invoice)]),
        ]);
    }

    /** নতুন কাস্টমার + কানেকশন। প্রথম বিল আজকের মধ্যে না দিলে রাতে বন্ধ হয়ে যায়। */
    public function store(Request $request, CustomerRegistrar $registrar): JsonResponse
    {
        $reseller = $this->reseller($request);
        $data = Arr::except(CustomerForm::validate($this->cleaned($request), null, $reseller->branch_id), self::OFFICE_ONLY);
        $connection = ServiceForm::validate($request);
        $package = Package::find($connection['package_id']);
        abort_if($package->status !== 'active', 422, 'এই প্যাকেজটি এখন নেওয়া যাবে না');

        $customer = DB::transaction(function () use ($registrar, $data, $connection, $reseller) {
            $customer = $registrar->create(['reseller_id' => $reseller->id, 'connection_date' => today()] + $data);
            $this->billing->openService($customer, CustomerLogin::fillService($connection, $customer), today(), 'full', dueDays: 0);

            return $customer;
        });

        return $this->ok(['id' => $customer->id], 'কাস্টমার যোগ হয়েছে। লাইন চালু রাখতে আজই বিল পরিশোধ করুন।', [], 201);
    }

    public function update(Request $request, Customer $customer, CustomerRegistrar $registrar): JsonResponse
    {
        $data = Arr::except(CustomerForm::validate($this->cleaned($request), $customer, $customer->branch_id), [...self::OFFICE_ONLY, 'connection_date']);
        if (isset($data['nid_number']) && $customer->kyc_status === 'verified') {
            unset($data['nid_number']); // অফিস যাচাই করা NID রিসেলার বদলাতে পারে না
        }
        $registrar->fill($customer, $data);
        $customer->save();

        return $this->ok(null, 'কাস্টমারের তথ্য সংরক্ষণ হয়েছে');
    }

    /** ইউজারনেম, পাসওয়ার্ড, MAC; প্যাকেজ বদল অফিস থেকে */
    public function updateService(Request $request, CustomerService $service): JsonResponse
    {
        $this->cleaned($request)->merge(['package_id' => $service->package_id, 'ip_address' => $service->ip_address]);
        $data = Arr::only(ServiceForm::validate($request, $service), ['username', 'password', 'mac_address']);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $service->update($data);

        return $this->ok(null, 'কানেকশন আপডেট হয়েছে');
    }

    /** বকেয়া বিল পরিশোধ, অথবা বকেয়া না থাকলে পরের মাসের রিচার্জ */
    public function recharge(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'invoice_id' => ['nullable', 'integer'],
            'service_id' => ['nullable', 'integer'],
            // স্ক্রিনে যে মেয়াদ দেখে রিচার্জ করছে; দুবার চাপলে দ্বিতীয়বার মিলবে না, তাই দুই মাসের টাকা কাটে না
            'expiry_at' => ['required_with:service_id', 'nullable', 'date'],
        ]);
        $renew = null;
        if (! empty($data['service_id'])) {
            $renew = $customer->services()->findOrFail($data['service_id']);
            if (! $renew->expiry_at?->equalTo($data['expiry_at'])) {
                return $this->fail('মেয়াদ এর মধ্যে বদলে গেছে, পেজটি রিফ্রেশ করে দেখুন', 409);
            }
        }
        $payment = $this->service->recharge($this->reseller($request), $customer, $data['invoice_id'] ?? null, $renew);

        return $this->ok(new PaymentResource($payment), "রিচার্জ হয়েছে, রসিদ {$payment->receipt_no}", [], 201);
    }

    public function transactions(Request $request): JsonResponse
    {
        return $this->paginated($this->service->ledger($request, $this->reseller($request))->paginate($this->perPage($request)), ResellerTransactionResource::class);
    }

    /** শেষ ১২ মাসের রিচার্জ ও কমিশন */
    public function commission(Request $request): JsonResponse
    {
        $reseller = $this->reseller($request);
        $from = now()->startOfMonth()->subMonths(11);
        $rows = ResellerTransaction::where('reseller_id', $reseller->id)->whereIn('type', ['recharge', 'refund', 'commission'])
            ->where('created_at', '>=', $from)->get(['type', 'debit', 'credit', 'created_at'])->groupBy(fn ($t) => $t->created_at->format('Y-m'));

        return $this->ok([
            'type' => $reseller->commission_type,
            'value' => (float) $reseller->commission_value,
            'months' => $rows->map(fn ($group, $month) => [
                'month' => $month,
                'count' => $group->where('type', 'recharge')->count() - $group->where('type', 'refund')->count(),
                'recharge' => round($group->where('type', 'recharge')->sum('debit') - $group->where('type', 'refund')->sum('credit'), 2),
                'commission' => round($group->where('type', 'commission')->sum('credit') - $group->where('type', 'commission')->sum('debit'), 2),
            ])->sortKeysDesc()->values(),
        ]);
    }

    private function reseller(Request $request): Reseller
    {
        return $request->user()->reseller;
    }

    private function cleaned(Request $request): Request
    {
        foreach (self::OFFICE_ONLY as $field) {
            $request->request->remove($field);
            $request->json()->remove($field);
        }

        return $request;
    }
}
