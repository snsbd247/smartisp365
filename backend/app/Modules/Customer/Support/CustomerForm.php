<?php

namespace App\Modules\Customer\Support;

use App\Modules\Customer\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** কাস্টমারের ফর্ম: Studio ও রিসেলার প্যানেলে একই নিয়ম */
final class CustomerForm
{
    /** @param  ?int  $branchId  ইউজার যে ব্রাঞ্চে বাঁধা; null = যেকোনো ব্রাঞ্চ বাছতে পারে */
    public static function validate(Request $request, ?Customer $customer, ?int $branchId): array
    {
        Rules::normalize($request);
        if ($branchId !== null) {
            $request->merge(['branch_id' => $branchId]);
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
