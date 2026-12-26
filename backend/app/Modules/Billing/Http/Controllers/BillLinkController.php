<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Http\Resources\InvoiceResource;
use App\Modules\Billing\Http\Resources\PaymentResource;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\BillLink;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Notification\Services\OtpService;
use App\Modules\Notification\Services\SmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/** বিল বা রসিদের লিংক: Studio থেকে পাঠানো, আর কাস্টমারের লগিন ছাড়া দেখা */
class BillLinkController extends Controller
{
    use ApiResponse;

    public function share(Request $request, SmsService $sms, string $type, int $id): JsonResponse
    {
        $via = $request->validate(['via' => ['required', 'in:link,whatsapp,sms']])['via'];
        $doc = ($type === 'invoice' ? Invoice::class : Payment::class)::findOrFail($id);
        $customer = $doc->customer()->first();
        abort_if(! $customer, 409, 'এই কাস্টমার মোছা আছে');
        abort_if(in_array($doc->status, ['cancelled', 'void'], true), 409, 'বাতিল করা বিল বা রসিদ পাঠানো যায় না');
        $number = SmsService::normalize($customer->mobile);
        abort_if($via !== 'link' && ! $number, 409, 'কাস্টমারের সঠিক মোবাইল নম্বর নেই');
        $text = BillLink::text($doc, $customer);

        if ($via === 'sms') {
            abort_unless($request->user()->can('sms.send'), 403, 'SMS পাঠানোর অনুমতি নেই');
            $key = $type === 'invoice' ? 'bill_link' : 'receipt_link';
            abort_if(! SmsService::template($key), 409, 'এই SMS টেমপ্লেট বন্ধ আছে (সেটিংস → SMS)');
            $sms->send($number, $text, ['customer_id' => $customer->id, 'template_key' => $key]);
        }
        AuditLogger::log('bill_shared', $doc, [], ['name' => $doc->number ?? $doc->receipt_no, 'via' => $via]);

        return $this->ok(['url' => BillLink::url($doc), 'text' => $text, 'whatsapp' => $number ? "https://wa.me/{$number}?text=".rawurlencode($text) : null],
            $via === 'sms' ? "{$customer->mobile} নম্বরে SMS পাঠানো হচ্ছে" : '');
    }

    /** ঠিকানা, নোট ও পুরো মোবাইল নম্বর দেখানো হয় না: লিংক অন্যের হাতে যেতে পারে */
    public function show(Request $request, string $token): JsonResponse
    {
        $doc = BillLink::find($token);
        $customer = $doc ? Customer::withoutGlobalScopes()->whereNull('deleted_at')->find($doc->customer_id) : null;
        abort_if(! $customer, 404, 'লিংকটা সঠিক নয়');
        $bill = $doc instanceof Invoice;
        $data = $bill
            ? (new InvoiceResource($doc->load(['items', 'allocations.payment'])))->resolve($request)
            : (new PaymentResource($doc->load('allocations.invoice')))->resolve($request);

        return $this->ok(['type' => $bill ? 'invoice' : 'payment', 'doc' => Arr::except($data, ['id', 'customer_id', 'note', 'generated_by', 'reference', 'void_reason', 'online', 'unallocated']) + [
            'customer' => ['code' => $customer->code, 'name' => $customer->name, 'mobile' => $customer->mobile ? OtpService::mask($customer->mobile) : null],
        ]]);
    }
}
