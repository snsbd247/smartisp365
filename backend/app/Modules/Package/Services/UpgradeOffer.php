<?php

namespace App\Modules\Package\Services;

use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Field\Models\ServiceRequest;
use App\Modules\Field\Services\ServiceRequestService;
use App\Modules\Package\Models\Package;
use App\Modules\Package\Support\UpsellSettings;

/**
 * পোর্টালে প্যাকেজ আপগ্রেডের অফার।
 * নিয়মিত বিল দেওয়া পুরোনো কাস্টমারকে তার চলতি প্যাকেজের ঠিক উপরের প্যাকেজগুলো দেখানো হয় —
 * "নিন" চাপলে আগের মতোই প্যাকেজ বদলের অনুরোধ (ServiceRequest) তৈরি হয়।
 */
final class UpgradeOffer
{
    /** @return array<int, array<string, mixed>> প্রতিটি লাইনের জন্য অফার; শর্ত না মিললে খালি */
    public static function forCustomer(Customer $customer): array
    {
        $s = UpsellSettings::all();
        if (! $s['enabled']) {
            return [];
        }
        if (! $s['allow_due'] && round((float) $customer->balance, 2) > 0) {
            return [];
        }
        $months = max(0, (int) $s['min_months']);
        if ($months > 0 && (! $customer->connection_date || $customer->connection_date->copy()->addMonths($months)->isFuture())) {
            return [];
        }
        $limit = max(1, (int) $s['max_offers']);
        $open = ServiceRequest::where('customer_id', $customer->id)->whereIn('status', ServiceRequest::ACTIVE)
            ->where('type', 'package')->pluck('customer_service_id')->all();
        $offers = [];
        foreach ($customer->services->where('status', 'active') as $line) {
            if (in_array($line->id, $open, true) || ! $line->package) {
                continue;
            }
            $better = self::better($line, $limit);
            if ($better !== []) {
                $offers[] = ['service_id' => $line->id, 'package' => $line->package->name, 'monthly' => round($line->fee() - $line->discount, 2), 'packages' => $better];
            }
        }

        return $offers;
    }

    /** চলতি প্যাকেজের চেয়ে বেশি স্পিডের, একই মেয়াদের, সস্তার দিক থেকে কয়েকটা প্যাকেজ */
    private static function better(CustomerService $line, int $limit): array
    {
        $now = $line->package;
        $packages = ServiceRequestService::packages([$line->connection_type])
            ->where('id', '!=', $now->id)
            ->where('download_kbps', '>', $now->download_kbps)
            ->where('price', '>', $now->price)
            ->where('validity_unit', $now->validity_unit)
            ->where('validity', $now->validity)
            ->orderBy('price')->limit($limit)
            ->get(['id', 'name', 'download_kbps', 'upload_kbps', 'price', 'validity', 'validity_unit', 'features']);

        return $packages->map(fn (Package $p) => [
            'id' => $p->id, 'name' => $p->name, 'download_kbps' => $p->download_kbps, 'upload_kbps' => $p->upload_kbps,
            'price' => round((float) $p->price, 2), 'extra' => round((float) $p->price - (float) $now->price, 2),
            'faster' => $now->download_kbps > 0 ? round($p->download_kbps / $now->download_kbps, 1) : null,
            'features' => $p->features ?: [],
        ])->values()->all();
    }
}
