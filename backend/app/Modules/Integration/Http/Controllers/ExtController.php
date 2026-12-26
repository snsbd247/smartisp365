<?php

namespace App\Modules\Integration\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Support\Rules;
use App\Modules\Field\Models\ConnectionRequest;
use App\Modules\Field\Services\RequestService;
use App\Modules\Package\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** /api/v1/ext — বাইরের সফটওয়্যারের জন্য। NID, পাসওয়ার্ড ও কানেকশনের গোপন তথ্য কখনো যায় না। */
class ExtController extends Controller
{
    use ApiResponse;

    public function me(Request $request): JsonResponse
    {
        return $this->ok($request->attributes->get('api_client')->only(['name', 'abilities']) + ['time' => now()->toIso8601String()]);
    }

    public function packages(): JsonResponse
    {
        return $this->ok(Package::where('status', 'active')->orderBy('price')->get(['id', 'name', 'connection_type', 'download_kbps', 'upload_kbps', 'price', 'validity', 'validity_unit']));
    }

    public function customers(Request $request): JsonResponse
    {
        $p = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:active,suspended,pending,free,left'], 'updated_since' => ['nullable', 'date']]);
        $mobile = Rules::mobile($p['search'] ?? null);

        return $this->paged(Customer::with(['area:id,name', 'zone:id,name', 'services.package:id,name'])
            ->when($p['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('code', $s)->orWhere('name', 'like', '%'.addcslashes($s, '%_\\').'%')
                ->when($mobile, fn ($q) => $q->orWhere('mobile', $mobile))))
            ->when($p['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($p['updated_since'] ?? null, fn ($q, $t) => $q->where('updated_at', '>=', Carbon::parse($t)->timezone(config('app.timezone'))))
            ->orderBy('id')->paginate($this->perPage($request))->through($this->customerData(...)));
    }

    public function customer(string $code): JsonResponse
    {
        return $this->ok($this->customerData(Customer::with(['area:id,name', 'zone:id,name', 'services.package:id,name'])->where('code', $code)->firstOrFail()));
    }

    public function invoices(Request $request, string $code): JsonResponse
    {
        $customer = Customer::where('code', $code)->firstOrFail();

        return $this->paged(Invoice::where('customer_id', $customer->id)->latest('id')->paginate($this->perPage($request))
            ->through(fn (Invoice $i) => $i->only(['number', 'status', 'total', 'paid', 'due']) + [
                'period_start' => $i->period_start?->toDateString(), 'period_end' => $i->period_end?->toDateString(),
                'due_date' => $i->due_date?->toDateString(), 'created_at' => $i->created_at->toIso8601String(),
            ]));
    }

    public function payments(Request $request): JsonResponse
    {
        $p = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);

        return $this->paged(Payment::with('customer:id,code,name')->where('status', 'verified')
            ->when($p['from'] ?? null, fn ($q, $d) => $q->where('paid_at', '>=', Carbon::parse($d)->startOfDay()))
            ->when($p['to'] ?? null, fn ($q, $d) => $q->where('paid_at', '<=', Carbon::parse($d)->endOfDay()))
            ->orderBy('id')->paginate($this->perPage($request))
            ->through(fn (Payment $x) => ['receipt_no' => $x->receipt_no, 'customer_code' => $x->customer?->code, 'customer_name' => $x->customer?->name,
                'amount' => (float) $x->amount, 'method' => $x->method, 'paid_at' => $x->paid_at->toIso8601String()]));
    }

    public function connectionRequest(Request $request, RequestService $requests): JsonResponse
    {
        Rules::normalize($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'mobile' => ['required', 'string', Rules::MOBILE], 'address' => ['required', 'string', 'max:500'],
            'package_id' => ['nullable', 'integer', 'exists:packages,id'], 'note' => ['nullable', 'string', 'max:500'],
        ]);
        if ($open = ConnectionRequest::where('mobile', $data['mobile'])->whereIn('status', ConnectionRequest::ACTIVE)->first()) {
            return $this->ok(['number' => $open->number, 'duplicate' => true], 'এই নম্বরে আগেই একটা আবেদন আছে');
        }

        return $this->ok(['number' => $requests->create($data, 'api', null, $request->ip())->number, 'duplicate' => false], 'আবেদন জমা হয়েছে', status: 201);
    }

    private function customerData(Customer $c): array
    {
        return $c->only(['code', 'name', 'mobile', 'email', 'address', 'status', 'balance']) + [
            'zone' => $c->zone?->name, 'area' => $c->area?->name, 'connection_date' => $c->connection_date?->toDateString(), 'updated_at' => $c->updated_at->toIso8601String(),
            'services' => $c->services->map(fn ($s) => ['package' => $s->package?->name, 'status' => $s->status, 'expiry_at' => $s->expiry_at?->toIso8601String()])->values(),
        ];
    }
}
