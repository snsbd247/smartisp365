<?php

namespace App\Modules\Core\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\ApiResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Branch (POP) → Zone → Area → সাব-এলাকা।
 * ব্রাঞ্চ-নির্দিষ্ট ইউজার (users.branch_id) শুধু নিজের ব্রাঞ্চের অংশ দেখে ও বদলায়; ব্রাঞ্চ যোগ/মুছতে পারে না।
 * কোনো জায়গা একবার তৈরি হলে অন্য ব্রাঞ্চ/জোনে সরানো যায় না — customers এ branch/zone/area তিনটাই আলাদা রাখা আছে।
 */
class LocationController extends Controller
{
    use ApiResponse;

    private const STATUS = ['sometimes', 'required', 'in:active,inactive'];

    /** পুরো গাছ একসাথে: branches[].zones[].areas[].children[] */
    public function index(Request $request): JsonResponse
    {
        $own = $request->user()->branch_id;

        $branches = Branch::query()
            ->when($own, fn ($q) => $q->whereKey($own))
            ->withCount(['customers', 'users'])
            ->with(['zones' => fn ($q) => $q->withCount('customers')->orderBy('name')])
            ->orderBy('name')
            ->get();

        $areas = Area::query()
            ->when($own, fn ($q) => $q->whereHas('zone', fn ($z) => $z->where('branch_id', $own)))
            ->withCount('customers')
            ->orderBy('name')
            ->get();
        $children = $areas->whereNotNull('parent_id')->groupBy('parent_id');
        $roots = $areas->whereNull('parent_id')->groupBy('zone_id');

        foreach ($branches->flatMap->zones as $zone) {
            $zone->setRelation('areas', ($roots[$zone->id] ?? collect())->values()->each(
                fn (Area $area) => $area->setRelation('children', ($children[$area->id] ?? collect())->values()),
            ));
        }

        return $this->ok($branches);
    }

    // ── Branch ─────────────────────────────────────────────

    public function storeBranch(Request $request): JsonResponse
    {
        abort_if($request->user()->branch_id !== null, 403);

        return $this->ok(Branch::create($this->branchData($request)), 'ব্রাঞ্চ যোগ হয়েছে', [], 201);
    }

    public function updateBranch(Request $request, Branch $branch): JsonResponse
    {
        $this->ensureBranch($request, $branch->id);
        $branch->update($this->branchData($request, $branch));

        return $this->ok($branch, 'ব্রাঞ্চ আপডেট হয়েছে');
    }

    public function destroyBranch(Request $request, Branch $branch): JsonResponse
    {
        abort_if($request->user()->branch_id !== null, 403);

        return $this->deleteUnused($branch, [
            'zones' => 'জোন', 'customers' => 'কাস্টমার', 'users' => 'ইউজার', 'resellers' => 'রিসেলার',
        ], 'ব্রাঞ্চ মুছে ফেলা হয়েছে');
    }

    private function branchData(Request $request, ?Branch $branch = null): array
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => mb_strtoupper(trim($request->input('code')))]);
        }

        return $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('branches')->ignore($branch)],
            'name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:20'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'status' => self::STATUS,
        ], ['code.regex' => 'কোডে শুধু ইংরেজি অক্ষর, সংখ্যা, - ও _ দেওয়া যাবে']);
    }

    // ── Zone ───────────────────────────────────────────────

    public function storeZone(Request $request): JsonResponse
    {
        $branchId = (int) $request->validate(['branch_id' => ['required', 'integer', 'exists:branches,id']])['branch_id'];
        $this->ensureBranch($request, $branchId);

        $zone = Zone::create($this->zoneData($request, $branchId) + ['branch_id' => $branchId]);

        return $this->ok($zone, 'জোন যোগ হয়েছে', [], 201);
    }

    public function updateZone(Request $request, Zone $zone): JsonResponse
    {
        $this->ensureBranch($request, $zone->branch_id);
        $zone->update($this->zoneData($request, $zone->branch_id, $zone));

        return $this->ok($zone, 'জোন আপডেট হয়েছে');
    }

    public function destroyZone(Request $request, Zone $zone): JsonResponse
    {
        $this->ensureBranch($request, $zone->branch_id);

        return $this->deleteUnused($zone, ['areas' => 'এলাকা', 'customers' => 'কাস্টমার'], 'জোন মুছে ফেলা হয়েছে');
    }

    private function zoneData(Request $request, int $branchId, ?Zone $zone = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100',
                Rule::unique('zones')->where('branch_id', $branchId)->ignore($zone)],
            'status' => self::STATUS,
        ], ['name.unique' => 'এই ব্রাঞ্চে এই নামের জোন আগে থেকেই আছে']);
    }

    // ── Area ───────────────────────────────────────────────

    public function storeArea(Request $request): JsonResponse
    {
        $ids = $request->validate([
            'zone_id' => ['required', 'integer', 'exists:zones,id'],
            // সাব-এলাকা এক স্তরই: parent নিজে মূল এলাকা ও একই জোনের হতে হবে
            'parent_id' => ['nullable', 'integer',
                Rule::exists('areas', 'id')->where('zone_id', $request->integer('zone_id'))->whereNull('parent_id')],
        ]);
        $this->ensureBranch($request, Zone::findOrFail($ids['zone_id'])->branch_id);
        $ids['parent_id'] ??= null;

        $area = Area::create($this->areaData($request, $ids['zone_id'], $ids['parent_id']) + $ids);

        return $this->ok($area, 'এলাকা যোগ হয়েছে', [], 201);
    }

    public function updateArea(Request $request, Area $area): JsonResponse
    {
        $this->ensureBranch($request, $area->zone->branch_id);
        $area->update($this->areaData($request, $area->zone_id, $area->parent_id, $area));

        return $this->ok($area->withoutRelations(), 'এলাকা আপডেট হয়েছে');
    }

    public function destroyArea(Request $request, Area $area): JsonResponse
    {
        $this->ensureBranch($request, $area->zone->branch_id);

        return $this->deleteUnused($area, ['children' => 'সাব-এলাকা', 'customers' => 'কাস্টমার'], 'এলাকা মুছে ফেলা হয়েছে');
    }

    private function areaData(Request $request, int $zoneId, ?int $parentId, ?Area $area = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100',
                Rule::unique('areas')->where('zone_id', $zoneId)->where('parent_id', $parentId)->ignore($area)],
            'is_coverage' => ['sometimes', 'boolean'],
            'status' => self::STATUS,
        ], ['name.unique' => 'এখানে এই নামের এলাকা আগে থেকেই আছে']);
    }

    // ── সহায়ক ─────────────────────────────────────────────

    private function ensureBranch(Request $request, int $branchId): void
    {
        abort_unless($request->user()->seesBranch($branchId), 403);
    }

    /**
     * ভেতরে কিছু থাকলে মোছা যাবে না (DB তে FK cascade আছে, তাই আগেই আটকানো দরকার)।
     *
     * @param  array<string, string>  $relations  relation => বাংলা নাম
     */
    private function deleteUnused(Model $model, array $relations, string $message): JsonResponse
    {
        foreach ($relations as $relation => $label) {
            if ($model->{$relation}()->exists()) {
                return $this->fail("এর অধীনে {$label} আছে, তাই মোছা যাবে না। দরকার হলে নিষ্ক্রিয় করুন।", 409);
            }
        }
        $model->delete();

        return $this->ok(null, $message);
    }
}
