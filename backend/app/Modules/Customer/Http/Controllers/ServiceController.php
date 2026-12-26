<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\Trash;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Support\CustomerLogin;
use App\Modules\Customer\Support\ServiceForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** কাস্টমারের কানেকশন */
class ServiceController extends Controller
{
    use ApiResponse;

    public function __construct(private BillingService $billing) {}

    /** নতুন কানেকশন + প্রথম বিল */
    public function store(Request $request, Customer $customer): JsonResponse
    {
        if ($customer->status === 'left') {
            return $this->fail('কাস্টমার কানেকশন ছেড়ে গেছে। আগে স্ট্যাটাস সক্রিয় করুন।', 409);
        }
        $data = CustomerLogin::fillService(ServiceForm::validate($request), $customer);
        $first = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'first_bill' => ['required', 'in:full,prorated,none'],
            'otc' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            // বিল ছাড়া শুরু (আগে থেকে চলা কানেকশন): বর্তমান মেয়াদ জানতে হবে
            'expiry_date' => ['nullable', 'date_format:Y-m-d', Rule::requiredIf($request->input('first_bill') === 'none' && $customer->status !== 'free')],
        ]);
        if ($first['first_bill'] === 'prorated' && empty($data['billing_day'])) {
            throw ValidationException::withMessages(['billing_day' => 'আংশিক মাসের বিলে মাসের কোন তারিখে বিল হবে তা দিন']);
        }
        $service = $this->billing->openService($customer, $data, Carbon::parse($first['start_date']), $first['first_bill'],
            (float) ($first['otc'] ?? 0), isset($first['expiry_date']) ? Carbon::parse($first['expiry_date']) : null);

        return $this->ok(['id' => $service->id], 'কানেকশন যোগ হয়েছে', [], 201);
    }

    /** প্যাকেজ বা দাম বদলালে পরের বিল থেকে কার্যকর */
    public function update(Request $request, CustomerService $service): JsonResponse
    {
        $data = ServiceForm::validate($request, $service);
        if (empty($data['password'])) {
            unset($data['password']); // ফাঁকা = আগেরটাই থাকবে
        }
        $service->update($data);

        return $this->ok(null, 'কানেকশন আপডেট হয়েছে');
    }

    /** হাতে বন্ধ/চালু */
    public function status(Request $request, CustomerService $service): JsonResponse
    {
        $status = $request->validate(['status' => ['required', 'in:active,suspended']])['status'];
        if ($status === 'active' && $service->expiry_at && $service->expiry_at->copy()->addDays($service->grace_days)->isPast()) {
            return $this->fail('মেয়াদ শেষ। বিল নিন, অথবা মেয়াদ বাড়ান।', 409);
        }
        $this->billing->setServiceStatus($service, $status, $status === 'suspended' ? 'manual' : null);

        return $this->ok(null, $status === 'active' ? 'কানেকশন চালু হয়েছে' : 'কানেকশন বন্ধ হয়েছে');
    }

    /** বিল ছাড়া মেয়াদ বদলানো (সময় দেওয়া, ভুল ঠিক করা) */
    public function expiry(Request $request, CustomerService $service): JsonResponse
    {
        $date = $request->validate(['expiry_date' => ['required', 'date_format:Y-m-d']])['expiry_date'];
        $this->billing->setExpiry($service, Carbon::parse($date));

        return $this->ok(null, 'মেয়াদ বদলানো হয়েছে');
    }

    /** অস্থায়ী মেয়াদ: কাস্টমার কয়েক দিনের মধ্যে টাকা দেবে বলেছে (BillingService::tempExtend) */
    public function tempExtend(Request $request, CustomerService $service): JsonResponse
    {
        $max = (int) BillingSettings::get('temp_extend_max_days');
        if ($max < 1) {
            return $this->fail('অস্থায়ী মেয়াদ বন্ধ আছে (বিলিং সেটিংস)', 409);
        }
        $data = $request->validate([
            'days' => ['required', 'integer', 'between:1,'.$max],
            'reason' => ['required', 'string', 'max:200'],
        ], ['days.between' => "১ থেকে {$max} দিন দেওয়া যায়"]);
        $until = $this->billing->tempExtend($service, (int) $data['days'], $data['reason'], $request->user()->can('billing.manage'));

        return $this->ok(['until' => $until->toIso8601String()], 'অস্থায়ী মেয়াদ দেওয়া হয়েছে: '.$until->format('d-m-Y').' পর্যন্ত');
    }

    public function invoice(CustomerService $service): JsonResponse
    {
        $invoice = $this->billing->nextInvoice($service, manual: true);

        return $this->ok(['id' => $invoice->id], "বিল {$invoice->number} তৈরি হয়েছে", [], 201);
    }

    /** PPPoE/Hotspot পাসওয়ার্ড দেখা; audit log এ যায় */
    public function password(CustomerService $service): JsonResponse
    {
        AuditLogger::log('service_password_viewed', $service);

        return $this->ok(['password' => $service->password])->header('Cache-Control', 'no-store');
    }

    public function destroy(CustomerService $service): JsonResponse
    {
        if ($service->invoices()->whereIn('status', ['unpaid', 'partial'])->exists()) {
            return $this->fail('এই কানেকশনের বকেয়া বিল আছে। আগে বিল পরিশোধ বা বাতিল করুন।', 409);
        }
        DB::transaction(function () use ($service) {
            Trash::put($service);
            $service->update(['username' => null]); // নামটা আবার ব্যবহার করা যাবে
            $service->delete();
            $this->billing->syncCustomerStatus($service->customer);
        });

        return $this->ok(null, 'কানেকশন মুছে ফেলা হয়েছে');
    }
}
