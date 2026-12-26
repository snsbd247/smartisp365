<?php

namespace App\Modules\Gis\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Location;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Gis\Models\MapNode;
use App\Modules\Gis\Services\GisView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** স্টাফ অ্যাপ: কাছের বক্স/পোল দেখা, ফোনের GPS দিয়ে নতুন জায়গা ও কাস্টমারের বাসা ম্যাপে বসানো */
class StaffGisController extends Controller
{
    use ApiResponse;

    public const ROLES = ['technician', 'field_staff'];

    private const POINT = ['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']];

    public function nearby(Request $request): JsonResponse
    {
        $this->gate($request);
        ['lat' => $lat, 'lng' => $lng] = $request->validate(self::POINT);
        // ~৩ কিমি এর চৌকো ঘরের ভেতর থেকে সবচেয়ে কাছের ৩০টা
        $nodes = MapNode::whereBetween('lat', [$lat - 0.027, $lat + 0.027])->whereBetween('lng', [$lng - 0.03, $lng + 0.03])->get()
            ->map(fn (MapNode $n) => $n->only(['id', 'type', 'name', 'lat', 'lng', 'address', 'notes']) + ['distance' => Location::meters((float) $lat, (float) $lng, $n->lat, $n->lng)])
            ->sortBy('distance')->take(30)->values();

        return $this->ok($nodes);
    }

    public function store(Request $request): JsonResponse
    {
        $this->gate($request);
        $data = $request->validate(GisController::nodeRules(), GisController::NODE_MESSAGES);
        $node = MapNode::create($data + ['branch_id' => $request->user()->branch_id, 'created_by' => $request->user()->id]);

        return $this->ok($node->only(['id', 'type', 'name', 'lat', 'lng']), 'ম্যাপে যোগ হয়েছে, অফিসও দেখতে পাচ্ছে', [], 201);
    }

    public function customerLocation(Request $request, Customer $customer): JsonResponse
    {
        $this->gate($request);
        $customer->update($request->validate(self::POINT));

        return $this->ok($customer->only(['id', 'lat', 'lng']), 'কাস্টমারের জায়গা সংরক্ষণ হয়েছে');
    }

    public function trace(int $service, GisView $view): JsonResponse
    {
        return $this->ok($view->trace(CustomerService::with('customer')->findOrFail($service)));
    }

    private function gate(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(self::ROLES), 403, 'ম্যাপে লেখার অনুমতি নেই');
    }
}
