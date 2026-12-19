<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Http\Resources\CustomerListResource;
use App\Modules\Customer\Http\Resources\CustomerResource;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Customer\Services\CustomerQuery;
use App\Modules\Customer\Services\CustomerRegistrar;
use App\Modules\Customer\Support\Rules;
use App\Modules\Package\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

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

        return $this->ok([
            'all_branches' => $own === null,
            'branches' => Branch::when($own, fn ($q) => $q->whereKey($own))->orderBy('name')->get(['id', 'name', 'code', 'status']),
            'zones' => Zone::when($own, fn ($q) => $q->where('branch_id', $own))->orderBy('name')->get(['id', 'branch_id', 'name', 'status']),
            'areas' => Area::when($own, fn ($q) => $q->whereHas('zone', fn ($z) => $z->where('branch_id', $own)))->orderBy('name')->get(['id', 'zone_id', 'parent_id', 'name', 'status']),
            'packages' => Package::orderBy('price')->get(['id', 'name', 'connection_type', 'price', 'validity', 'validity_unit', 'status']),
            'resellers' => Reseller::when($own, fn ($q) => $q->where('branch_id', $own))->orderBy('name')->get(['id', 'name', 'status']),
            'billing' => BillingSettings::all(),
        ]);
    }

    public function show(Customer $customer): JsonResponse
    {
        return $this->ok(new CustomerResource($customer->load(['branch', 'zone', 'area.parent', 'reseller', 'services.package', 'documents'])));
    }

    public function store(Request $request): JsonResponse
    {
        $customer = $this->registrar->create($this->data($request) + ['connection_date' => today()]);

        return $this->ok(new CustomerResource($customer->refresh()), 'কাস্টমার যোগ হয়েছে', [], 201);
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        $data = $this->data($request, $customer);
        DB::transaction(function () use ($customer, $data) {
            $nidBefore = $customer->nid_hash;
            $this->registrar->fill($customer, $data);
            if ($customer->nid_hash !== $nidBefore && $customer->kyc_status === 'verified') {
                $customer->kyc_status = 'pending'; // NID বদলালে আবার যাচাই লাগবে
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

    /** কাস্টমার পোর্টালের (/login) পাসওয়ার্ড */
    public function portal(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'portal_enabled' => ['required', 'boolean'],
            'password' => ['nullable', Password::min(6)],
        ]);
        $customer->portal_enabled = $data['portal_enabled'];
        if (! empty($data['password'])) {
            $customer->portal_password = $data['password'];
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

    private function data(Request $request, ?Customer $customer = null): array
    {
        Rules::normalize($request);
        $own = $request->user()->branch_id;
        if ($own !== null) {
            $request->merge(['branch_id' => $own]);
        }
        $branch = $request->integer('branch_id');
        $zone = $request->integer('zone_id');

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('customers')->ignore($customer)],
            'name' => ['required', 'string', 'max:150'],
            'father_name' => ['nullable', 'string', 'max:150'],
            'mobile' => ['required', 'string', Rules::MOBILE],
            'alt_mobile' => ['nullable', 'string', Rules::MOBILE],
            'email' => ['nullable', 'email', 'max:150'],
            'nid_number' => ['sometimes', 'nullable', 'string', Rules::NID],
            'dob' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'address' => ['required', 'string', 'max:500'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'zone_id' => ['nullable', 'integer', Rule::exists('zones', 'id')->where('branch_id', $branch)],
            'area_id' => ['nullable', 'integer', Rule::exists('areas', 'id')->where('zone_id', $zone)],
            'reseller_id' => ['nullable', 'integer', Rule::exists('resellers', 'id')->whereNull('deleted_at')],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'connection_date' => ['nullable', 'date_format:Y-m-d'],
            'referrer' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['code.regex' => 'কোডে শুধু ইংরেজি অক্ষর, সংখ্যা, - ও _ দেওয়া যাবে', 'nid_number.regex' => 'NID ১০, ১৩ বা ১৭ সংখ্যার হতে হবে']);
        if ($customer && empty($data['code'])) {
            unset($data['code']);
        }

        return $data;
    }
}
