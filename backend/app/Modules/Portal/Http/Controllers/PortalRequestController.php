<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Http\Resources\CustomerSelfResource;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Support\Rules;
use App\Modules\Field\Models\ServiceRequest;
use App\Modules\Field\Services\FieldView;
use App\Modules\Field\Services\ServiceRequestService;
use App\Modules\Gis\Support\GisSettings;
use App\Modules\Notification\Services\OtpService;
use App\Modules\Notification\Services\SmsSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/** পোর্টাল → অনুরোধ: প্যাকেজ বদল, লাইন সরানো, আর একমাত্র যে তথ্য কাস্টমার নিজে বদলাতে পারে: সেকেন্ডারি মোবাইল */
class PortalRequestController extends Controller
{
    use ApiResponse;

    public function __construct(private ServiceRequestService $requests) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->mine($request)->with(FieldView::SERVICE_RELATIONS)->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (ServiceRequest $r) => FieldView::service($r, portal: true)), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    /** ফর্মের জন্য: লাইন, নেওয়া যায় এমন প্যাকেজ, নিজের ব্রাঞ্চের জোন ও এলাকা */
    public function options(Request $request): JsonResponse
    {
        $customer = $this->me($request);
        $lines = CustomerService::with('package')->where('customer_id', $customer->id)->whereIn('status', ['active', 'suspended'])->get();
        $open = $this->mine($request)->whereIn('status', ServiceRequest::ACTIVE)->get(['customer_service_id', 'type']);
        $zones = Zone::where('branch_id', $customer->branch_id)->orderBy('name')->get(['id', 'name']);

        return $this->ok([
            'services' => $lines->map(fn (CustomerService $s) => ['id' => $s->id, 'connection_type' => $s->connection_type, 'username' => $s->username, 'package_id' => $s->package_id,
                'package' => $s->package?->name, 'monthly' => max(0.0, $s->fee() - $s->discount), 'discount' => $s->discount,
                'open' => $open->where('customer_service_id', $s->id)->pluck('type')->values()])->values(),
            'packages' => ServiceRequestService::packages($lines->pluck('connection_type')->unique()->all())->orderBy('price')
                ->get(['id', 'name', 'connection_type', 'download_kbps', 'upload_kbps', 'price', 'validity', 'validity_unit']),
            'zones' => $zones, 'areas' => Area::whereIn('zone_id', $zones->pluck('id'))->orderBy('name')->get(['id', 'zone_id', 'name']),
            'address' => $customer->address, 'map' => Arr::only(GisSettings::all(), ['tile_url', 'tile_attribution', 'lat', 'lng', 'zoom']),
        ]);
    }

    public function changePackage(Request $request): JsonResponse
    {
        $data = $request->validate(['customer_service_id' => ['required', 'integer'], 'package_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:500']],
            ['package_id.required' => 'নতুন প্যাকেজ বাছুন']);
        $created = $this->requests->changePackage($this->me($request), $data['customer_service_id'], $data['package_id'], $data['note'] ?? null, $request->ip());

        return $this->sent($created);
    }

    public function transfer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_service_id' => ['required', 'integer'], 'address' => ['required', 'string', 'max:500'], 'zone_id' => ['nullable', 'integer'], 'area_id' => ['nullable', 'integer'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:20,27'], 'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:87,93'],
            'preferred_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+1 year'], 'note' => ['nullable', 'string', 'max:500'],
        ], ['address.required' => 'নতুন ঠিকানা লিখুন', 'preferred_date.after_or_equal' => 'আজ বা পরের তারিখ দিন']);

        return $this->sent($this->requests->transfer($this->me($request), $data['customer_service_id'], $data, $request->ip()));
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $this->requests->withdraw($this->mine($request)->findOrFail($id));

        return $this->ok(null, 'অনুরোধ তুলে নেওয়া হয়েছে');
    }

    /** সেকেন্ডারি মোবাইল যোগ বা বদল। SMS চালু থাকলে আগে নতুন নম্বরে কোড যায়; এই নম্বরে লগিন বা পাসওয়ার্ড হয় না */
    public function altMobile(Request $request, OtpService $otp): JsonResponse
    {
        $request->merge(['mobile' => Rules::mobile($request->input('mobile'))]);
        $data = $request->validate(['mobile' => ['required', Rules::MOBILE], 'code' => ['nullable', 'digits:6']],
            ['mobile.required' => 'মোবাইল নম্বর দিন', 'mobile.regex' => 'সঠিক মোবাইল নম্বর দিন (01XXXXXXXXX)', 'code.digits' => '৬ অঙ্কের কোড দিন']);
        $customer = $this->me($request);
        if ($data['mobile'] === Rules::mobile($customer->mobile)) {
            return $this->fail('এটাই আপনার মূল নম্বর, অন্য একটা দিন', 422, ['mobile' => ['এটাই আপনার মূল নম্বর, অন্য একটা দিন']]);
        }
        if (SmsSettings::live()) {
            if (empty($data['code'])) {
                $otp->send($data['mobile'], 'alt_mobile', $customer, $request->ip());

                return $this->ok(['code_sent' => true], 'নতুন নম্বরে কোড পাঠানো হয়েছে');
            }
            if (! $otp->verify($data['mobile'], 'alt_mobile', $data['code'])) {
                return $this->fail('কোড সঠিক নয় বা মেয়াদ শেষ', 422, ['code' => ['কোড সঠিক নয় বা মেয়াদ শেষ']]);
            }
        }
        $customer->update(['alt_mobile' => $data['mobile']]);

        return $this->ok(['code_sent' => false, 'user' => new CustomerSelfResource($customer)], 'সেকেন্ডারি মোবাইল সংরক্ষণ হয়েছে');
    }

    private function sent(ServiceRequest $created): JsonResponse
    {
        return $this->ok(FieldView::service($created->fresh(FieldView::SERVICE_RELATIONS), portal: true), "অনুরোধ {$created->number} পাঠানো হয়েছে", [], 201);
    }

    /** পোর্টালে BranchScope চলে না, তাই নিজেরটাই */
    private function mine(Request $request)
    {
        return ServiceRequest::withoutGlobalScopes()->where('customer_id', $request->user()->id);
    }

    private function me(Request $request): Customer
    {
        return Customer::withoutGlobalScopes()->findOrFail($request->user()->id);
    }
}
