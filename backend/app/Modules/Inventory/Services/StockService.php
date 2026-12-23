<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\InventorySerial;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Notification\Models\Alert;
use App\Modules\Notification\Services\AlertCenter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * স্টকের একমাত্র দরজা (architecture.md §৭ট): প্রতিটা ঢোকা/বের হওয়া stock_movements এ, গুদামের পরিমাণ stock_balances এ।
 * সব কাজ ডাকা পক্ষের DB transaction এর ভেতরে চলে; balance এর সারি lock করে, তাই একসাথে দুজন বিক্রি করলেও মাইনাস হয় না।
 * সিরিয়ালের প্রোডাক্টে প্রতিটা সিরিয়ালের আলাদা movement (qty ১)।
 */
class StockService
{
    /** যে ধরনে ঢোকা মাল গড় খরচ বদলায় (নতুন কেনা) */
    private const COSTED = ['opening', 'purchase'];

    public function __construct(private AlertCenter $alerts) {}

    /**
     * মাল ঢোকানো। $serials = নতুন সিরিয়াল [['serial'=>, 'mac'=>]] (কেনা/শুরুর স্টক) অথবা আগের InventorySerial (ফেরত, ট্রান্সফার)
     *
     * @param  list<array{serial: string, mac?: ?string}|InventorySerial>  $serials
     * @return list<InventorySerial>
     */
    public function add(Warehouse $warehouse, Product $product, float $qty, string $type, array $ctx = [], ?float $unitCost = null, array $serials = []): array
    {
        $qty = round($qty, 2);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => 'পরিমাণ শূন্যের বেশি হতে হবে']);
        }
        $unitCost = round($unitCost ?? $product->avg_cost, 2);
        if (in_array($type, self::COSTED, true)) {
            $this->updateCost($product, $qty, $unitCost);
        }

        if (! $product->track_serial) {
            $this->record($warehouse, $product, $qty, $type, $unitCost, $ctx);
            $this->checkLow($product);

            return [];
        }
        if (count($serials) !== (int) $qty || abs($qty - (int) $qty) > 0.001) {
            throw ValidationException::withMessages(['serials' => "{$product->name}: যতটা ততটা সিরিয়াল দিতে হবে ({$qty}টা)"]);
        }
        $out = [];
        foreach ($serials as $serial) {
            if (! $serial instanceof InventorySerial) {
                $serial = $this->newSerial($product, $serial, $unitCost, $ctx['purchase_order_id'] ?? null);
            }
            $serial->update(['status' => 'in_stock', 'warehouse_id' => $warehouse->id, 'customer_id' => null]);
            $this->record($warehouse, $product, 1, $type, $serial->unit_cost ?: $unitCost, $ctx + ['inventory_serial_id' => $serial->id]);
            $out[] = $serial;
        }
        $this->checkLow($product);

        return $out;
    }

    /**
     * মাল বের করা। সিরিয়ালের প্রোডাক্টে $serialIds দিতে হয় (এই গুদামে in_stock থাকতে হবে)।
     *
     * @param  list<int>  $serialIds
     * @return array{cost: float, serials: list<InventorySerial>} cost = মোট খরচ (লাভের হিসাবে)
     */
    public function remove(Warehouse $warehouse, Product $product, float $qty, string $type, array $ctx = [], array $serialIds = [], ?string $serialStatus = null): array
    {
        $qty = round($qty, 2);
        if ($qty <= 0) {
            throw ValidationException::withMessages(['quantity' => 'পরিমাণ শূন্যের বেশি হতে হবে']);
        }
        if (! $product->track_serial) {
            $this->record($warehouse, $product, -$qty, $type, $product->avg_cost, $ctx);
            $this->checkLow($product);

            return ['cost' => round($qty * $product->avg_cost, 2), 'serials' => []];
        }
        $serialIds = array_values(array_unique(array_map('intval', $serialIds)));
        if (count($serialIds) !== (int) $qty || abs($qty - (int) $qty) > 0.001) {
            throw ValidationException::withMessages(['serials' => "{$product->name}: কোন কোন সিরিয়াল যাচ্ছে তা বাছুন ({$qty}টা)"]);
        }
        $serials = InventorySerial::whereIn('id', $serialIds)->lockForUpdate()->get();
        $bad = $serials->filter(fn (InventorySerial $s) => $s->product_id !== $product->id || $s->status !== 'in_stock' || $s->warehouse_id !== $warehouse->id);
        if ($serials->count() !== count($serialIds) || $bad->isNotEmpty()) {
            throw ValidationException::withMessages(['serials' => "{$product->name}: বাছাই করা সিরিয়াল এই গুদামে নেই"]);
        }
        $cost = 0.0;
        foreach ($serials as $serial) {
            $this->record($warehouse, $product, -1, $type, $serial->unit_cost, $ctx + ['inventory_serial_id' => $serial->id]);
            $serial->update(['status' => $serialStatus ?? 'in_stock', 'warehouse_id' => null, 'customer_id' => $ctx['customer_id'] ?? null]);
            $cost += $serial->unit_cost;
        }
        $this->checkLow($product);

        return ['cost' => round($cost, 2), 'serials' => $serials->all()];
    }

    /**
     * এক গুদাম থেকে আরেকটায় (টেকনিশিয়ানকে দেওয়া = issue, ফেরত = return)
     *
     * @param  list<int>  $serialIds
     */
    public function transfer(Warehouse $from, Warehouse $to, Product $product, float $qty, array $serialIds = [], ?string $note = null): void
    {
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to_warehouse_id' => 'একই গুদামে পাঠানো যায় না']);
        }
        $type = match (true) {
            $to->isTechnician() && ! $from->isTechnician() => 'issue',
            $from->isTechnician() && ! $to->isTechnician() => 'return',
            default => 'transfer',
        };
        $batch = (string) Str::uuid();
        $out = $this->remove($from, $product, $qty, $type, ['counterpart_warehouse_id' => $to->id, 'batch' => $batch, 'note' => $note], $serialIds);
        $this->add($to, $product, $qty, $type, ['counterpart_warehouse_id' => $from->id, 'batch' => $batch, 'note' => $note],
            $qty > 0 ? $out['cost'] / $qty : null, $out['serials']);
    }

    /** গোনা পরিমাণে মেলানো; সিরিয়ালের প্রোডাক্টে নয় (সেখানে নষ্ট/ফেরত দিয়ে) */
    public function adjust(Warehouse $warehouse, Product $product, float $counted, string $note): ?StockMovement
    {
        if ($product->track_serial) {
            throw ValidationException::withMessages(['product_id' => "{$product->name}: সিরিয়ালের প্রোডাক্ট গুনে মেলানো যায় না — নষ্ট বা ফেরত দিয়ে ঠিক করুন"]);
        }
        $current = $this->quantity($warehouse, $product);
        $diff = round($counted - $current, 2);
        if ($diff === 0.0) {
            return null;
        }
        $movement = $this->record($warehouse, $product, $diff, 'adjustment', $product->avg_cost, ['note' => $note]);
        $this->checkLow($product);

        return $movement;
    }

    public function quantity(Warehouse $warehouse, Product $product): float
    {
        return (float) (StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->value('quantity') ?? 0);
    }

    /** টেকনিশিয়ানের হাতের মালের "গুদাম" (না থাকলে তৈরি) */
    public static function technicianWarehouse(User $user): Warehouse
    {
        return Warehouse::withoutGlobalScopes()->firstOrCreate(['user_id' => $user->id],
            ['name' => $user->name, 'type' => 'technician', 'branch_id' => $user->branch_id]);
    }

    /** দোকানের (store) গুদামগুলোতে মোট কত আছে — কম স্টকের অ্যালার্টের হিসাব */
    public static function storeQuantity(Product $product): float
    {
        return (float) StockBalance::where('product_id', $product->id)
            ->whereIn('warehouse_id', Warehouse::withoutGlobalScopes()->where('type', 'store')->select('id'))->sum('quantity');
    }

    // ────────────────────────────────────────────────

    private function record(Warehouse $warehouse, Product $product, float $qty, string $type, float $unitCost, array $ctx): StockMovement
    {
        $balance = StockBalance::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->lockForUpdate()->first()
            ?? StockBalance::create(['warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'quantity' => 0]);
        $after = round($balance->quantity + $qty, 2);
        if ($after < 0) {
            throw ValidationException::withMessages(['quantity' => "{$product->name}: {$warehouse->name} এ আছে {$balance->quantity} {$this->unit($product)}, এর বেশি দেওয়া যায় না"]);
        }
        $balance->update(['quantity' => $after]);

        return StockMovement::create([
            'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'type' => $type, 'quantity' => $qty, 'balance_after' => $after,
            'unit_cost' => round($unitCost, 2), 'created_by' => Auth::guard('web')->id(),
        ] + array_intersect_key($ctx, array_flip(['ref_type', 'ref_id', 'batch', 'counterpart_warehouse_id', 'customer_id', 'inventory_serial_id', 'ticket_id', 'work_order_id', 'note'])));
    }

    /** গড় খরচ: (আগের মোট × আগের গড় + নতুন × দাম) ÷ মোট */
    private function updateCost(Product $product, float $qty, float $unitCost): void
    {
        $product->refresh();
        $have = max(0.0, (float) StockBalance::where('product_id', $product->id)->sum('quantity'));
        $avg = $have + $qty > 0 ? ($have * $product->avg_cost + $qty * $unitCost) / ($have + $qty) : $unitCost;
        $product->forceFill(['avg_cost' => round($avg, 2), 'purchase_price' => $unitCost])->saveQuietly();
    }

    private function newSerial(Product $product, array $data, float $unitCost, ?int $orderId): InventorySerial
    {
        $serial = trim((string) ($data['serial'] ?? ''));
        if ($serial === '') {
            throw ValidationException::withMessages(['serials' => "{$product->name}: সিরিয়াল খালি রাখা যায় না"]);
        }
        if (InventorySerial::where('product_id', $product->id)->where('serial', $serial)->exists()) {
            throw ValidationException::withMessages(['serials' => "{$product->name}: সিরিয়াল {$serial} আগেই আছে"]);
        }
        $mac = isset($data['mac']) && trim($data['mac']) !== '' ? self::mac($data['mac']) : null;

        return InventorySerial::create(['product_id' => $product->id, 'serial' => $serial, 'mac' => $mac, 'unit_cost' => $unitCost,
            'purchase_order_id' => $orderId, 'status' => 'in_stock']);
    }

    /** AA:BB:CC:DD:EE:FF আকারে */
    public static function mac(string $mac): string
    {
        $hex = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $mac));
        if (strlen($hex) !== 12) {
            throw ValidationException::withMessages(['serials' => "MAC {$mac} ঠিক নয় (১২টা hex অক্ষর)"]);
        }

        return implode(':', str_split($hex, 2));
    }

    public function checkLow(Product $product): void
    {
        $key = "stock:low:{$product->id}";
        $have = self::storeQuantity($product);
        $low = $product->min_stock > 0 && $product->is_active && $have < $product->min_stock;
        // transaction শেষ হলে — কাজ বাতিল হলে অ্যালার্টও নয়
        DB::afterCommit(fn () => $low
            ? $this->alerts->raise($key, 'inventory', Alert::WARNING, "কম স্টক: {$product->name} — গুদামে আছে {$have} {$this->unit($product)}, সর্বনিম্ন {$product->min_stock}")
            : $this->alerts->resolve($key));
    }

    private function unit(Product $product): string
    {
        return ['pcs' => 'পিস', 'meter' => 'মিটার', 'box' => 'বক্স', 'roll' => 'রোল'][$product->unit] ?? $product->unit;
    }

    /** @return Collection<int, Warehouse> */
    public static function storeWarehouses(): Collection
    {
        return Warehouse::where('type', 'store')->where('is_active', true)->orderBy('name')->get();
    }
}
