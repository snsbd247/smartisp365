<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use Illuminate\Validation\ValidationException;

/** কাস্টমার ছাড়া কাজের জায়গা (টিকেট, আবেদন, ওয়ার্ক অর্ডার): এলাকা → জোন → ব্রাঞ্চ মিলিয়ে, ইউজারের সীমা দেখে */
final class Location
{
    /** @return array{branch_id: ?int, zone_id: ?int, area_id: ?int, reseller_id: null} */
    public static function resolve(array $data, ?User $by): array
    {
        $area = empty($data['area_id']) ? null : Area::find($data['area_id']);
        $zone = $area ? Zone::find($area->zone_id) : (empty($data['zone_id']) ? null : Zone::find($data['zone_id']));
        if ((! empty($data['area_id']) && ! $area) || (! empty($data['zone_id']) && (! $zone || $zone->id != $data['zone_id']))) {
            throw ValidationException::withMessages(['zone_id' => 'জোন/এলাকা মিলছে না']);
        }
        $branchId = $zone?->branch_id ?? ($data['branch_id'] ?? null) ?? $by?->branch_id ?? self::onlyBranch();
        if ($by && ! $by->seesBranch($branchId)) {
            throw ValidationException::withMessages(['branch_id' => 'এই ব্রাঞ্চে কাজ খোলার অনুমতি নেই']);
        }
        if ($by?->locationScope() && (! $zone || ! $by->allowsLocation($zone->id, $area?->id))) {
            throw ValidationException::withMessages(['zone_id' => 'আপনার সীমার ভেতরের জোন/এলাকা দিন']);
        }

        return ['branch_id' => $branchId, 'zone_id' => $zone?->id, 'area_id' => $area?->id, 'reseller_id' => null];
    }

    /** ব্রাঞ্চ একটাই হলে ফর্মে জিজ্ঞেস করা হয় না, সেটাই ধরা হয় */
    private static function onlyBranch(): ?int
    {
        $ids = Branch::limit(2)->pluck('id');

        return $ids->count() === 1 ? $ids[0] : null;
    }

    /** দুই জায়গার দূরত্ব, মিটারে */
    public static function meters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return (int) round(12742000 * asin(min(1, sqrt($a))));
    }
}
