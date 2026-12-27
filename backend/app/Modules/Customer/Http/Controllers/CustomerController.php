<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\Trash;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Http\Resources\CustomerListResource;
use App\Modules\Customer\Http\Resources\CustomerResource;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Customer\Services\CustomerQuery;
use App\Modules\Customer\Services\CustomerRegistrar;
use App\Modules\Customer\Support\CustomerForm;
use App\Modules\Package\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Studio → কাস্টমার */
class CustomerController extends Controller
{
    use ApiResponse;

    public function __construct(private CustomerQuery $query, private CustomerRegistrar $registrar, private BillingService $billing) {}

    public function index(Request $request): JsonResponse
    {
        $customers = $this->query->build($request)
            ->with(['area', 'zone', 'branch', 'services.package', 'reseller'])
            ->paginate($this->perPage($request));

        return $this->paginated($customers, CustomerListResource::class);
    }

    /** ফর্ম ও ফিল্টারের ড্রপডাউন */
    public function options(Request $request): JsonResponse
    {
        $own = $request->user()->branch_id;
        $scope = $request->user()->locationScope(); // জোন/এলাকায় সীমিত ইউজার শুধু নিজেরগুলো দেখে

        return $this->ok([
            'all_branches' => $own === null,
            'branches' => Branch::when($own, fn ($q) => $q->whereKey($own))->orderBy('name')->get(['id', 'name', 'code', 'status']),
            'zones' => Zone::when($own, fn ($q) => $q->where('branch_id', $own))
                ->when($scope, fn ($q) => $q->where(fn ($w) => $w->whereIn('id', $scope['zones'] ?: [0])
                    ->orWhereIn('id', Area::whereIn('id', $scope['areas'] ?: [0])->select('zone_id'))))
                ->orderBy('name')->get(['id', 'branch_id', 'name', 'status']),
            'areas' => Area::when($own, fn ($q) => $q->whereHas('zone', fn ($z) => $z->where('branch_id', $own)))
                ->when($scope, fn ($q) => $q->where(fn ($w) => $w->whereIn('zone_id', $scope['zones'] ?: [0])->orWhereIn('id', $scope['areas'] ?: [0])))
                ->orderBy('name')->get(['id', 'zone_id', 'parent_id', 'name', 'status']),
            'packages' => Package::orderBy('price')->get(['id', 'name', 'connection_type', 'price', 'validity', 'validity_unit', 'status']),
            'resellers' => Reseller::when($own, fn ($q) => $q->where('branch_id', $own))->orderBy('name')->get(['id', 'name', 'status']),
            'billing' => BillingSettings::all(),
        ]);
    }

    /** তালিকার উপরের কার্ড ও মেনুর সংখ্যা: স্ট্যাটাস অনুযায়ী কতজন, কতজনের KYC যাচাই বাকি */
    public function summary(): JsonResponse
    {
        return $this->ok([
            'by_status' => (object) Customer::selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->all(),
            'kyc_pending' => Customer::where('kyc_status', 'pending')->whereNotIn('status', Customer::NOT_MONTHLY)->count(),
        ]);
    }

    public function show(Customer $customer): JsonResponse
    {
        return $this->ok(new CustomerResource($customer->load(['branch', 'zone', 'area.parent', 'reseller', 'services.package', 'documents'])));
    }

    public function store(Request $request): JsonResponse
    {
        $data = CustomerForm::validate($request, null, $request->user()->branch_id);
        $this->ensureLocation($request, $data);
        $customer = $this->registrar->create($data + ['connection_date' => today()]);

        return $this->ok(new CustomerResource($customer->refresh()), 'কাস্টমার যোগ হয়েছে', [], 201);
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        $data = CustomerForm::validate($request, $customer, $request->user()->branch_id);
        $this->ensureLocation($request, $data);
        DB::transaction(function () use ($customer, $data) {
            $nidBefore = $customer->nid_hash;
            $this->registrar->fill($customer, $data);
            if ($customer->nid_hash !== $nidBefore && $customer->kyc_status === 'verified') {
                $customer->kyc_status = 'pending'; // NID বদলালে আবার যাচাই লাগবে
            }
            if ($customer->isDirty('mobile')) {
                $customer->mobile_verified_at = null; // নতুন নম্বর আবার যাচাই করতে হবে
            }
            $customer->save();
        });

        return $this->show($customer->refresh());
    }

    /** কোনো হিসাব না থাকলেই মোছা যায়; না হলে "ছেড়ে গেছে" করতে হবে */
    public function destroy(Customer $customer): JsonResponse
    {
        if ($customer->invoices()->exists() || $customer->payments()->exists()) {
            return $this->fail('এই কাস্টমারের বিল বা পেমেন্ট আছে, তাই মোছা যাবে না। স্ট্যাটাস "বন্ধ" করুন।', 409);
        }
        DB::transaction(function () use ($customer) {
            Trash::put($customer, $customer->services->all());
            foreach ($customer->services as $service) {
                $service->update(['username' => null]);
                $service->delete();
            }
            // একই কোড আবার ব্যবহার করা যাবে; আগেরটা audit log এ থাকে
            $customer->update(['code' => 'X'.$customer->id.'-'.mb_substr($customer->code, 0, 10)]);
            $customer->delete();
        });

        return $this->ok(null, 'কাস্টমার মুছে ফেলা হয়েছে');
    }

    /** left = কানেকশন ছেড়ে গেছে, free = বিল হয় না, active = স্বাভাবিক */
    public function status(Request $request, Customer $customer): JsonResponse
    {
        $status = $request->validate(['status' => ['required', 'in:active,free,left']])['status'];
        $this->billing->setCustomerStatus($customer, $status);

        return $this->show($customer->refresh());
    }

    /** নতুন নোট উপরে বসে, নিচে কে কখন লিখেছে; পুরোনো নোট থাকে */
    public function note(Request $request, Customer $customer): JsonResponse
    {
        $text = trim($request->validate(['note' => ['required', 'string', 'max:500']])['note']);
        $notes = $text."\n— ".now()->format('d-m-Y, h:i A').', '.$request->user()->name.($customer->notes ? "\n\n".$customer->notes : '');
        if (mb_strlen($notes) > 2000) { // এডিট ফর্মের সীমা
            return $this->fail('নোট অনেক জমে গেছে। "তথ্য সম্পাদনা" থেকে পুরোনো নোট কমিয়ে নিন।', 422);
        }
        $customer->update(['notes' => $notes]);

        return $this->ok(null, 'নোট যোগ হয়েছে');
    }

    /** কাস্টমার পোর্টালের (/login) পাসওয়ার্ড */
    public function portal(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'portal_enabled' => ['required', 'boolean'],
            'password' => ['nullable', Password::min(6)],
            'use_mobile' => ['sometimes', 'boolean'], // আবার মোবাইল নম্বরই পাসওয়ার্ড
        ]);
        $customer->portal_enabled = $data['portal_enabled'];
        if (! empty($data['password'])) {
            $customer->setPortalPassword($data['password']);
        } elseif (! empty($data['use_mobile'])) {
            $customer->setPortalPassword(null);
        }
        $customer->save();

        return $this->ok(null, 'পোর্টাল সেটিংস সংরক্ষণ হয়েছে');
    }

    /** পুরো NID নম্বর; দেখলেই audit log এ যায় */
    public function nid(Customer $customer): JsonResponse
    {
        AuditLogger::log('nid_viewed', $customer);

        return $this->ok(['nid_number' => $customer->nid_number])->header('Cache-Control', 'no-store');
    }

    public function kyc(Request $request, Customer $customer): JsonResponse
    {
        $status = $request->validate(['kyc_status' => ['required', 'in:pending,verified,rejected']])['kyc_status'];
        if ($status === 'verified' && (! $customer->nid_hash || ! $customer->documents()->where('type', 'nid_front')->exists())) {
            return $this->fail('যাচাই করতে NID নম্বর আর NID এর সামনের ছবি লাগবে', 409);
        }
        $customer->update(['kyc_status' => $status]);

        return $this->show($customer->refresh());
    }

    /** জোন/এলাকায় সীমিত ইউজার নিজের সীমার বাইরে কাস্টমার রাখতে পারে না */
    private function ensureLocation(Request $request, array $data): void
    {
        if (! $request->user()->allowsLocation($data['zone_id'] ?? null, $data['area_id'] ?? null)) {
            throw ValidationException::withMessages(['zone_id' => 'এই জোন/এলাকা আপনার সীমার বাইরে']);
        }
    }
}
