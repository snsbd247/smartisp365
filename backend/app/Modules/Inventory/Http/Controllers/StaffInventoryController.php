<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\InventorySerial;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\DeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** স্টাফ অ্যাপ: আমার হাতে কী মাল আছে, কাস্টমারের লাইনে কত খরচ হলো */
class StaffInventoryController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $warehouse = Warehouse::withoutGlobalScopes()->where('user_id', $request->user()->id)->first();
        if (! $warehouse) {
            return $this->ok(['items' => [], 'serials' => [], 'recent' => []]);
        }

        return $this->ok([
            'items' => StockBalance::with('product:id,name,unit,track_serial')->where('warehouse_id', $warehouse->id)->where('quantity', '>', 0)->get()
                ->map(fn (StockBalance $b) => ['product' => $b->product->only(['id', 'name', 'unit', 'track_serial']), 'quantity' => $b->quantity])->sortBy('product.name')->values(),
            'serials' => InventorySerial::with('product:id,name')->where('warehouse_id', $warehouse->id)->where('status', 'in_stock')->orderBy('serial')->get()
                ->map(fn (InventorySerial $s) => ['id' => $s->id, 'serial' => $s->serial, 'mac' => $s->mac, 'product_id' => $s->product_id]),
            'recent' => StockMovement::with(['product:id,name,unit', 'customer:id,code,name', 'serial:id,serial', 'counterpart:id,name,type', 'warehouse:id,name,type'])
                ->where('warehouse_id', $warehouse->id)->latest('id')->limit(30)->get()->map(fn (StockMovement $m) => StockController::movement($m)),
        ]);
    }

    /** নিজের হাতের মাল থেকে কাস্টমারের লাইনে */
    public function install(Request $request, DeviceService $devices): JsonResponse
    {
        $data = $request->validate(StockController::installRules());
        $warehouse = Warehouse::withoutGlobalScopes()->where('user_id', $request->user()->id)->first();
        if (! $warehouse) {
            return $this->fail('আপনার কাছে কোনো মাল নেই', 409);
        }
        $customer = Customer::findOrFail($data['customer_id']); // স্টাফের ব্রাঞ্চ/এলাকার কাস্টমার
        $result = $devices->install($customer, $warehouse, $data);

        return $this->ok(['devices' => count($result)], 'লেখা হয়েছে', [], 201);
    }
}
