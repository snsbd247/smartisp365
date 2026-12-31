<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Coupon;
use App\Modules\Billing\Services\CouponService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Studio → বিলিং → কুপন: তৈরি, বদল, বন্ধ, আর কাস্টমারের বিলে বসানো */
class CouponController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $coupons = Coupon::withCount('redemptions')
            ->when($request->string('q')->trim()->value(), fn ($q, $term) => $q->where('code', 'like', "%{$term}%"))
            ->when($request->string('status')->value(), fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('id')->paginate(min((int) $request->integer('per_page', 20), 100));

        return $this->ok($coupons->items(), '', ['page' => $coupons->currentPage(), 'per_page' => $coupons->perPage(),
            'total' => $coupons->total(), 'last_page' => $coupons->lastPage()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['code'] = Str::upper($data['code']);
        if (Coupon::where('code', $data['code'])->exists()) {
            throw new ConflictHttpException('এই কোডের কুপন আগেই আছে');
        }
        $coupon = Coupon::create($data + ['created_by' => Auth::guard('web')->id()]);
        AuditLogger::log('created', $coupon, [], ['code' => $coupon->code]);

        return $this->ok($coupon, 'কুপন তৈরি হয়েছে', status: 201);
    }

    public function update(Request $request, Coupon $coupon): JsonResponse
    {
        $before = $coupon->only(['value', 'max_uses', 'expires_at', 'status']);
        $coupon->update($this->validated($request, $coupon));
        AuditLogger::log('updated', $coupon, $before, $coupon->only(['value', 'max_uses', 'expires_at', 'status']));

        return $this->ok($coupon, 'কুপন আপডেট হয়েছে');
    }

    public function destroy(Coupon $coupon): JsonResponse
    {
        if ($coupon->used_count > 0) {
            $coupon->update(['status' => 'inactive']);

            return $this->ok(null, 'কুপনটি ব্যবহার হয়েছে, তাই মুছে না দিয়ে বন্ধ করা হয়েছে');
        }
        $coupon->delete();
        AuditLogger::log('deleted', $coupon, [], ['code' => $coupon->code]);

        return $this->ok(null, 'কুপন মুছে ফেলা হয়েছে');
    }

    /** কাস্টমারের খোলা বিলে কুপনের ছাড় */
    public function redeem(Request $request, Customer $customer, CouponService $coupons): JsonResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:24']])['code'];
        $result = $coupons->redeem($customer, $code);

        return $this->ok(['amount' => $result['amount'], 'invoice_id' => $result['invoice_id']],
            "কুপনের ছাড় বসেছে: ৳{$result['amount']}");
    }

    private function validated(Request $request, ?Coupon $coupon = null): array
    {
        return $request->validate([
            'code' => [$coupon ? 'sometimes' : 'required', 'string', 'max:24', 'regex:/^[A-Za-z0-9_-]+$/'],
            'type' => [$coupon ? 'sometimes' : 'required', Rule::in(['fixed', 'percent'])],
            'value' => ['required', 'numeric', 'min:0.01', $request->input('type') === 'percent' ? 'max:100' : 'max:1000000'],
            'max_uses' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
