<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\Referral;
use App\Modules\Customer\Services\ReferralService;
use App\Modules\Customer\Support\ReferralSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Studio → রেফারেল: তালিকা, সেটিংস, আর কাস্টমারে কোড বসানো */
class ReferralController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $rows = Referral::with(['referrer:id,code,name', 'referred:id,code,name'])
            ->when($request->string('status')->value(), fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('id')->paginate(min((int) $request->integer('per_page', 20), 100));

        return $this->ok($rows->items(), '', ['page' => $rows->currentPage(), 'per_page' => $rows->perPage(),
            'total' => $rows->total(), 'last_page' => $rows->lastPage(), 'settings' => ReferralSettings::all()]);
    }

    public function settings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'reward_amount' => ['required', 'numeric', 'min:0', 'max:100000'],
            'reward_referred' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);
        foreach ($data as $key => $value) {
            Setting::put(ReferralSettings::GROUP, $key, $value);
        }
        AuditLogger::log('settings_updated', null, [], ['group' => ReferralSettings::GROUP] + $data);

        return $this->ok(ReferralSettings::all(), 'রেফারেল সেটিংস সংরক্ষিত হয়েছে');
    }

    /** কাস্টমারের নিজের কোড ও হিসাব */
    public function show(Customer $customer, ReferralService $referrals): JsonResponse
    {
        return $this->ok($referrals->summary($customer));
    }

    /** এই কাস্টমারকে কে এনেছে — রেফারেল কোড দিয়ে */
    public function attach(Request $request, Customer $customer, ReferralService $referrals): JsonResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:16']])['code'];

        return $this->ok($referrals->attach($customer, $code), 'রেফারেল যুক্ত হয়েছে', status: 201);
    }
}
