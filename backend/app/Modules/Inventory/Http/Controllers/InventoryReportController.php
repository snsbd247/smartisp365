<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Xlsx;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductSaleItem;
use App\Modules\Inventory\Models\PurchaseOrderItem;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Vendor;
use App\Modules\Inventory\Models\VendorPayment;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** ইনভেন্টরির রিপোর্ট: স্টক ও মূল্য, বিক্রি ও লাভ, পারচেজ, টেকনিশিয়ানের কাছে থাকা মাল — JSON ও Excel */
class InventoryReportController extends Controller
{
    use ApiResponse;

    public const KEYS = ['stock', 'sales', 'purchases', 'technicians'];

    private const TITLES = ['stock' => 'স্টক ও মূল্য', 'sales' => 'বিক্রি ও লাভ', 'purchases' => 'পারচেজ ও সাপ্লায়ার', 'technicians' => 'টেকনিশিয়ানের কাছে থাকা মাল'];

    private const UNITS = ['pcs' => 'পিস', 'meter' => 'মিটার', 'box' => 'বক্স', 'roll' => 'রোল'];

    public function show(Request $request, string $report): JsonResponse
    {
        return $this->ok($this->build($report, $this->params($request)));
    }

    public function export(Request $request, string $report): BinaryFileResponse
    {
        $data = $this->build($report, $this->params($request));
        AuditLogger::log('report_exported', null, [], ['report' => "inventory_{$report}", 'rows' => count($data['rows'])]);
        $columns = $data['columns'];
        $rows = array_map(fn ($row) => array_map(fn ($c) => $c['type'] === 'unit' ? (self::UNITS[$row[$c['key']] ?? ''] ?? $row[$c['key']] ?? '') : ($row[$c['key']] ?? ''), $columns), $data['rows']);
        if ($data['totals']) {
            $rows[] = array_map(fn ($c, $i) => $i === 0 ? 'মোট' : ($data['totals'][$c['key']] ?? ''), $columns, array_keys($columns));
        }
        $before = [[$data['title']]];
        if ($data['period']) {
            $before[] = ['সময়কাল: '.Carbon::parse($data['period']['from'])->format('d-m-Y').' থেকে '.Carbon::parse($data['period']['to'])->format('d-m-Y')];
        }
        $before[] = ['তৈরি: '.now()->format('d-m-Y h:i A')];

        return Xlsx::download("inventory-{$report}-".now()->format('Y-m-d').'.xlsx', array_column($columns, 'label'), $rows, $before);
    }

    private function build(string $key, array $p): array
    {
        $report = match ($key) {
            'stock' => $this->stock($p),
            'sales' => $this->sales($p),
            'purchases' => $this->purchases($p),
            'technicians' => $this->technicians(),
        };

        return ['key' => $key, 'title' => self::TITLES[$key]] + $report + ['period' => null, 'totals' => null];
    }

    private function stock(array $p): array
    {
        $balances = StockBalance::query()->whereIn('warehouse_id', Warehouse::query()->when($p['warehouse_id'] ?? null, fn ($q, $v) => $q->whereKey($v))->select('id'))
            ->with('warehouse:id,type')->get()->groupBy('product_id');
        $rows = Product::with('category:id,name')->when($p['category_id'] ?? null, fn ($q, $v) => $q->where('category_id', $v))->orderBy('name')->get()
            ->map(function (Product $product) use ($balances) {
                $b = $balances->get($product->id, collect());
                $store = round((float) $b->filter(fn ($x) => $x->warehouse?->type === 'store')->sum('quantity'), 2);
                $tech = round((float) $b->filter(fn ($x) => $x->warehouse?->type === 'technician')->sum('quantity'), 2);

                return ['product' => $product->name, 'category' => $product->category?->name, 'unit' => $product->unit, 'store_qty' => $store, 'technician_qty' => $tech,
                    'total_qty' => round($store + $tech, 2), 'avg_cost' => $product->avg_cost, 'value' => round(($store + $tech) * $product->avg_cost, 2),
                    'min_stock' => $product->min_stock ?: null, 'low' => $product->min_stock > 0 && $store < $product->min_stock];
            })->filter(fn ($r) => $r['total_qty'] != 0 || $r['min_stock'])->values();

        return [
            'columns' => [$this->col('product', 'প্রোডাক্ট'), $this->col('category', 'ক্যাটাগরি'), $this->col('unit', 'একক', 'unit'),
                $this->col('store_qty', 'গুদামে', 'number'), $this->col('technician_qty', 'টেকনিশিয়ানের কাছে', 'number'), $this->col('total_qty', 'মোট', 'number'),
                $this->col('avg_cost', 'গড় খরচ', 'money'), $this->col('value', 'মূল্য', 'money'), $this->col('min_stock', 'সর্বনিম্ন', 'number')],
            'rows' => $rows->all(),
            'totals' => ['value' => round((float) $rows->sum('value'), 2)],
            'summary' => ['products' => $rows->count(), 'low' => $rows->where('low', true)->count()],
        ];
    }

    private function sales(array $p): array
    {
        [$from, $to] = $this->period($p);
        $items = ProductSaleItem::with('product:id,name,unit')
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed')->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())
                ->whereIn('warehouse_id', Warehouse::select('id')))
            ->with('sale:id,discount,subtotal')->get();
        $rows = $items->groupBy('product_id')->map(function (Collection $g) {
            // বিক্রির ছাড় প্রোডাক্টগুলোর মধ্যে ভাগ করে
            $revenue = $g->sum(fn (ProductSaleItem $i) => $i->amount - ($i->sale->subtotal > 0 ? $i->sale->discount * $i->amount / $i->sale->subtotal : 0));
            $cost = $g->sum(fn (ProductSaleItem $i) => $i->cost_price * $i->quantity);

            return ['product' => $g->first()->product?->name, 'unit' => $g->first()->product?->unit, 'quantity' => round((float) $g->sum('quantity'), 2),
                'revenue' => round($revenue, 2), 'cost' => round($cost, 2), 'profit' => round($revenue - $cost, 2)];
        })->sortByDesc('revenue')->values();

        return [
            'columns' => [$this->col('product', 'প্রোডাক্ট'), $this->col('unit', 'একক', 'unit'), $this->col('quantity', 'পরিমাণ', 'number'),
                $this->col('revenue', 'বিক্রি', 'money'), $this->col('cost', 'খরচ', 'money'), $this->col('profit', 'লাভ', 'money')],
            'rows' => $rows->all(), 'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'totals' => ['quantity' => null, 'revenue' => round((float) $rows->sum('revenue'), 2), 'cost' => round((float) $rows->sum('cost'), 2), 'profit' => round((float) $rows->sum('profit'), 2)],
        ];
    }

    private function purchases(array $p): array
    {
        [$from, $to] = $this->period($p);
        $items = PurchaseOrderItem::whereHas('order', fn ($q) => $q->whereIn('status', ['ordered', 'partial', 'received'])
            ->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->whereIn('warehouse_id', Warehouse::select('id')))
            ->with('order:id,vendor_id')->get();
        $paid = VendorPayment::where('status', 'valid')->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->groupBy('vendor_id')->selectRaw('vendor_id, sum(amount) as amount')->pluck('amount', 'vendor_id');
        $vendors = Vendor::orderBy('name')->get();
        $rows = $vendors->map(function (Vendor $v) use ($items, $paid) {
            $own = $items->filter(fn ($i) => $i->order->vendor_id === $v->id);

            return ['vendor' => $v->name, 'orders' => $own->pluck('purchase_order_id')->unique()->count(), 'ordered' => round((float) $own->sum('amount'), 2),
                'received' => round((float) $own->sum(fn ($i) => $i->received_qty * $i->unit_price), 2), 'paid' => round((float) ($paid[$v->id] ?? 0), 2), 'balance' => $v->balance];
        })->filter(fn ($r) => $r['orders'] || $r['paid'] || $r['balance'])->values();

        return [
            'columns' => [$this->col('vendor', 'সাপ্লায়ার'), $this->col('orders', 'অর্ডার', 'number'), $this->col('ordered', 'অর্ডারের দাম', 'money'),
                $this->col('received', 'মাল এসেছে', 'money'), $this->col('paid', 'এই সময়ে দেওয়া', 'money'), $this->col('balance', 'এখন পাওনা', 'money')],
            'rows' => $rows->all(), 'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'totals' => ['orders' => $rows->sum('orders'), 'ordered' => round((float) $rows->sum('ordered'), 2), 'received' => round((float) $rows->sum('received'), 2),
                'paid' => round((float) $rows->sum('paid'), 2), 'balance' => round((float) $rows->sum('balance'), 2)],
        ];
    }

    private function technicians(): array
    {
        $rows = StockBalance::with(['product:id,name,unit,avg_cost', 'warehouse.user:id,name'])->where('quantity', '!=', 0)
            ->whereIn('warehouse_id', Warehouse::where('type', 'technician')->select('id'))->get()
            ->sortBy(fn ($b) => $b->warehouse->name.'|'.$b->product->name)
            ->map(fn (StockBalance $b) => ['technician' => $b->warehouse->user?->name ?? $b->warehouse->name, 'product' => $b->product->name, 'unit' => $b->product->unit,
                'quantity' => $b->quantity, 'value' => round($b->quantity * $b->product->avg_cost, 2)])->values();

        return [
            'columns' => [$this->col('technician', 'টেকনিশিয়ান'), $this->col('product', 'প্রোডাক্ট'), $this->col('unit', 'একক', 'unit'),
                $this->col('quantity', 'পরিমাণ', 'number'), $this->col('value', 'মূল্য', 'money')],
            'rows' => $rows->all(), 'totals' => ['value' => round((float) $rows->sum('value'), 2)],
        ];
    }

    private function params(Request $request): array
    {
        return $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'warehouse_id' => ['nullable', 'integer'], 'category_id' => ['nullable', 'integer']]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function period(array $p): array
    {
        return [isset($p['from']) ? Carbon::parse($p['from']) : now()->startOfMonth(), isset($p['to']) ? Carbon::parse($p['to']) : today()];
    }

    private function col(string $key, string $label, string $type = 'text'): array
    {
        return compact('key', 'label', 'type');
    }
}
