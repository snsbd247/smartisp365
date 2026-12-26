<?php

namespace App\Modules\Customer\Support;

use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Support\NetworkSettings;
use App\Modules\Package\Models\Package;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** কানেকশনের ফর্ম: Studio ও রিসেলার প্যানেলে একই নিয়ম। নতুন লাইনে ফাঁকা ইউজারনেম ও পাসওয়ার্ড CustomerLogin বসায় */
final class ServiceForm
{
    public static function validate(Request $request, ?CustomerService $service = null): array
    {
        $request->merge(['mac_address' => Rules::mac($request->input('mac_address'))]);
        $package = Package::find($request->integer('package_id'));
        $type = $package?->connection_type;
        $login = in_array($type, ['pppoe', 'hotspot'], true);

        $data = $request->validate([
            'package_id' => ['required', 'integer', Rule::exists('packages', 'id')->whereNull('deleted_at')],
            'username' => [$login && $service ? 'required' : 'nullable', 'string', 'max:100', Rules::USERNAME, Rule::unique('customer_services')->ignore($service)],
            'password' => ['nullable', 'string', 'max:100'],
            'ip_address' => [$type === 'static' ? 'required' : 'nullable', 'ip', Rule::unique('customer_services')->whereNull('deleted_at')->ignore($service)],
            'mac_address' => ['nullable', Rules::MAC],
            'monthly_fee' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'billing_day' => ['nullable', 'integer', 'between:1,28'],
            'grace_days' => ['nullable', 'integer', 'between:0,60'],
            'router_id' => ['sometimes', 'nullable', 'integer', Rule::exists('routers', 'id')->whereNull('deleted_at')],
        ], ['username.regex' => 'ইউজারনেমে শুধু ইংরেজি অক্ষর, সংখ্যা ও . _ @ - দেওয়া যাবে']);

        if (! $package->isRecurring()) {
            throw ValidationException::withMessages(['package_id' => 'এটি ভাউচারের প্যাকেজ, কানেকশনে দেওয়া যাবে না']);
        }
        if (! $request->user()?->can('customers.manage')) {
            unset($data['router_id']); // রিসেলার রাউটার বাছে না
        }
        if (! $service && empty($data['router_id'])) {
            $data['router_id'] = self::defaultRouter();
        }
        $data['discount'] = (float) ($data['discount'] ?? 0);
        $data['grace_days'] = (int) ($data['grace_days'] ?? 0);
        if ($data['discount'] > ($data['monthly_fee'] ?? $package->price)) {
            throw ValidationException::withMessages(['discount' => 'ছাড় মাসিক বিলের চেয়ে বেশি হতে পারবে না']);
        }

        return $data + ['connection_type' => $type];
    }

    /** না বাছলে: সেটিংসের রাউটার, অথবা একটাই থাকলে সেটা */
    private static function defaultRouter(): ?int
    {
        $routers = Router::withoutGlobalScope('branch')->where('is_active', true)->pluck('id');
        $default = NetworkSettings::get('default_router_id');

        return $routers->contains($default) ? $default : ($routers->count() === 1 ? $routers->first() : null);
    }
}
