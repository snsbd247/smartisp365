<?php

namespace App\Modules\Demo\Services\Parts;

use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Demo\Services\DemoWorld;
use App\Modules\Inventory\Models\CustomerDevice;
use App\Modules\Inventory\Models\InventorySerial;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductCategory;
use App\Modules\Inventory\Models\PurchaseOrder;
use App\Modules\Inventory\Models\Vendor;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\DeviceService;
use App\Modules\Inventory\Services\PurchaseService;
use App\Modules\Inventory\Services\SaleService;
use App\Modules\Inventory\Services\StockService;

/** প্রোডাক্ট, সাপ্লায়ার, কেনা, গুদাম, টেকনিশিয়ানের হাতে মাল, বিক্রি, ফেরত ও নষ্ট */
final class Stock
{
    /** চাবি => [ক্যাটাগরি, নাম, একক, সিরিয়াল, ধরন, কেনা দাম, বেচা দাম, কম স্টক] */
    private const PRODUCTS = [
        'onu' => ['ONU', 'XPON ONU 1GE', 'pcs', true, 'onu', 850, 1300, 8], 'onuwifi' => ['ONU', 'XPON ONU + WiFi', 'pcs', true, 'onu', 1650, 2300, 4],
        'router' => ['রাউটার', 'ডুয়াল ব্যান্ড রাউটার AC1200', 'pcs', true, 'router', 1850, 2400, 5], 'router300' => ['রাউটার', 'রাউটার 300 Mbps', 'pcs', true, 'router', 950, 1350, 5],
        'cable' => ['ক্যাবল', 'ড্রপ ক্যাবল (২ কোর)', 'meter', false, null, 6, 12, 1000], 'fiber' => ['ক্যাবল', 'ফাইবার ক্যাবল ২৪ কোর', 'meter', false, null, 32, 0, 500],
        'connector' => ['কানেক্টর', 'ফাস্ট কানেক্টর SC/APC', 'pcs', false, null, 18, 40, 100], 'patch' => ['কানেক্টর', 'প্যাচ কর্ড SC-SC ৩ মিটার', 'pcs', false, null, 45, 100, 20],
        'splitter' => ['স্প্লিটার', 'PLC স্প্লিটার ১:৮', 'pcs', false, null, 380, 600, 60],
    ];

    public function __construct(private DemoWorld $w, private PurchaseService $purchases, private StockService $stock, private DeviceService $devices, private SaleService $sales, private VoucherService $vouchers) {}

    public function build(): void
    {
        $w = $this->w;
        $categories = [];
        foreach (self::PRODUCTS as $key => [$category, $name, $unit, $serial, $device, $buy, $sell, $min]) {
            $categories[$category] ??= ProductCategory::create(['name' => $category.' (ডেমো)']);
            $w->things["product.{$key}"] = Product::create(['category_id' => $categories[$category]->id, 'name' => $name, 'sku' => 'DEMO-'.strtoupper($key), 'unit' => $unit, 'track_serial' => $serial,
                'device_type' => $device, 'purchase_price' => $buy, 'sale_price' => $sell, 'min_stock' => $min]);
        }
        foreach ([['fiberhub', 'ফাইবার হাব ট্রেডার্স', 'equipment', 0], ['netgear', 'নেট গ্যালারি', 'equipment', 0], ['iig', 'সংযোগ আইআইজি লিমিটেড', 'bandwidth', 45000], ['pole', 'বিদ্যুৎ খুঁটি ভাড়া', 'service', 0]] as $i => [$key, $name, $type, $monthly]) {
            $w->things["vendor.{$key}"] = Vendor::create(['name' => $name, 'mobile' => $w->mobile(700 + $i), 'address' => 'ঢাকা', 'type' => $type, 'monthly_bill' => $monthly, 'bin' => '00012'.(3456 + $i).'-0'.($i + 1).'01']);
        }
        $this->purchases->opening($w->things['vendor.fiberhub'], 12000);
        foreach ([0, 1] as $b) {
            $w->things["store.{$b}"] = Warehouse::create(['name' => ['সাভার গুদাম', 'আশুলিয়া গুদাম'][$b], 'branch_id' => $w->things["branch.{$b}"]->id, 'address' => $w->things["branch.{$b}"]->address]);
        }
        $first = $w->start->copy()->setTime(9, 30);
        $w->on($first, fn () => $this->buy('fiberhub', 0, ['onu' => 34, 'cable' => 4000, 'connector' => 400, 'patch' => 80, 'splitter' => 12], 20000));
        $w->on($first->copy()->addMinutes(20), fn () => $this->buy('netgear', 1, ['onu' => 14, 'router300' => 10, 'cable' => 2000, 'connector' => 200, 'patch' => 30], 15000));
        $w->on($first->copy()->addMinutes(40), fn () => $this->buy('netgear', 0, ['onuwifi' => 8, 'router' => 12, 'router300' => 10, 'fiber' => 3000], 25000));
        $w->on($first->copy()->addHour(), fn () => $this->handOut());
        $w->on($w->start->copy()->addMonths(2)->addDays(8)->setTime(11, 15), fn () => $this->buy('fiberhub', 0, ['onu' => 20, 'cable' => 2000, 'connector' => 150], 15000));
        $w->on($w->now->copy()->subDays(9)->setTime(12, 10), fn () => $this->buy('netgear', 0, ['router' => 10, 'onuwifi' => 6, 'splitter' => 20], 0, 0.5)); // অর্ধেক মাল এসেছে
        $w->on($w->now->copy()->subDay()->setTime(16, 20), fn () => $this->order('fiberhub', 1, ['onu' => 20, 'patch' => 50])); // এখনো আসেনি
        $w->monthly(12, '15:30', fn ($at) => $this->sell($at));
        $w->monthly(20, '16:00', fn ($at) => $this->sell($at));
        $w->monthly(24, '17:10', fn () => $this->settleVendors());
        $w->on($w->now->copy()->subDays(20)->setTime(17, 40), function () {
            $store = $this->w->things['store.0'];
            $this->stock->adjust($store, $this->w->things['product.connector']->fresh(), max(0, $this->stock->quantity($store, $this->w->things['product.connector']) - 14), 'মাস শেষের গোনায় কম পাওয়া গেছে');
        });
    }

    private function order(string $vendor, int $store, array $items): PurchaseOrder
    {
        $lines = array_map(fn ($key, $qty) => ['product_id' => $this->w->things["product.{$key}"]->id, 'quantity' => $qty, 'unit_price' => self::PRODUCTS[$key][5]], array_keys($items), $items);
        $net = array_sum(array_map(fn ($l) => $l['quantity'] * $l['unit_price'], $lines));

        return $this->purchases->create(['vendor_id' => $this->w->things["vendor.{$vendor}"]->id, 'warehouse_id' => $this->w->things["store.{$store}"]->id, 'date' => today()->toDateString(), 'vendor_bill_no' => 'B-'.mt_rand(1000, 9999),
            'supplier_challan_no' => 'CH-'.mt_rand(1000, 9999), 'vat_amount' => round($net * 0.05, 2), 'items' => $lines]);
    }

    private function buy(string $vendor, int $store, array $items, float $paid, float $part = 1): void
    {
        $order = $this->order($vendor, $store, $items);
        $lines = [];
        foreach ($order->items()->with('product')->get() as $item) {
            $qty = (int) ceil($item->quantity * $part);
            $lines[] = ['item_id' => $item->id, 'quantity' => $qty, 'serials' => $item->product->track_serial ? array_map(fn () => $this->serial($item->product->device_type), range(1, $qty)) : []];
        }
        $this->purchases->receive($order, $lines, today());
        if ($paid > 0) {
            $this->purchases->pay($this->w->things["vendor.{$vendor}"]->fresh(), ['date' => today()->toDateString(), 'amount' => $paid, 'method' => 'bank', 'money_account_id' => $this->w->money('bank')->id,
                'purchase_order_id' => $order->id, 'reference' => 'CHQ-'.mt_rand(100000, 999999)]);
        }
    }

    private function serial(?string $type): array
    {
        return $type === 'onu' ? ['serial' => 'HWTC'.strtoupper(sprintf('%08x', mt_rand(0x10000000, 0x7FFFFFFF))), 'mac' => $this->w->mac('48:57:54')]
            : ['serial' => '22'.mt_rand(100000000, 999999999), 'mac' => $this->w->mac('C0:06:C3')];
    }

    /** টেকনিশিয়ানদের হাতে কিছু মাল */
    private function handOut(): void
    {
        foreach (['technician' => 0, 'technician2' => 1, 'technician3' => 0] as $key => $store) {
            $to = StockService::technicianWarehouse($this->w->users[$key]);
            $from = $this->w->things["store.{$store}"];
            foreach (['cable' => 250, 'connector' => 30, 'patch' => 5] as $product => $qty) {
                $this->stock->transfer($from, $to, $this->w->things["product.{$product}"]->fresh(), $qty);
            }
            $onu = $this->w->things['product.onu']->fresh();
            $this->stock->transfer($from, $to, $onu, 2, $this->free($from, $onu, 2));
        }
    }

    /** @return list<int> গুদামে থাকা সিরিয়াল */
    public function free(Warehouse $warehouse, Product $product, int $count): array
    {
        return InventorySerial::where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->where('status', 'in_stock')->orderBy('id')->limit($count)->pluck('id')->all();
    }

    /** নতুন লাইনে ONU, ক্যাবল ও কানেক্টর; কারও কারও ভাড়ার রাউটার */
    public function install(Customer $customer, int $store, bool $rentRouter): void
    {
        $warehouse = $this->w->things["store.{$store}"];
        $onu = $this->w->things['product.onu']->fresh();
        $service = $customer->services()->first();
        $items = [];
        if ($ids = $this->free($warehouse, $onu, 1)) {
            $items[] = ['product_id' => $onu->id, 'quantity' => 1, 'serial_ids' => $ids];
        }
        foreach (['cable' => mt_rand(40, 130), 'connector' => 2] as $key => $qty) {
            $product = $this->w->things["product.{$key}"]->fresh();
            if ($this->stock->quantity($warehouse, $product) >= $qty) {
                $items[] = ['product_id' => $product->id, 'quantity' => $qty];
            }
        }
        $items && $this->devices->install($customer, $warehouse, ['customer_service_id' => $service?->id, 'ownership' => 'free', 'items' => $items]);
        $router = $this->w->things['product.router300']->fresh();
        if ($rentRouter && ($ids = $this->free($warehouse, $router, 1))) {
            $this->devices->install($customer, $warehouse, ['customer_service_id' => $service?->id, 'ownership' => 'rent', 'monthly_rent' => 50, 'deposit' => 500,
                'items' => [['product_id' => $router->id, 'quantity' => 1, 'serial_ids' => $ids]]]);
        }
    }

    /** ছেড়ে যাওয়া কাস্টমারের ডিভাইস ফেরত */
    public function takeBack(Customer $customer, int $store): void
    {
        foreach (CustomerDevice::where('customer_id', $customer->id)->where('status', 'installed')->where('ownership', '!=', 'sold')->get() as $device) {
            $this->devices->returnDevice($device, $this->w->things["store.{$store}"], $this->w->chance(25), $device->deposit > 0 ? 'cash' : null, 'লাইন বন্ধ, ডিভাইস ফেরত');
        }
    }

    private function sell($at): void
    {
        $w = $this->w;
        $store = $w->things['store.0'];
        $router = $w->things['product.router']->fresh();
        $cash = ['date' => $at->toDateString(), 'warehouse_id' => $store->id, 'method' => 'cash', 'money_account_id' => $w->money('cash')->id];
        if ($at->day === 12 && ($ids = $this->free($store, $router, 1)) && ($customer = Customer::where('status', 'active')->whereNull('reseller_id')->orderBy('id')->skip($at->month)->first())) {
            // অর্ধেক নগদ, বাকিটা বিলে
            $this->sales->sell($cash + ['customer_id' => $customer->id, 'customer_service_id' => $customer->services()->value('id'), 'discount' => 100, 'paid' => 1300,
                'items' => [['product_id' => $router->id, 'quantity' => 1, 'unit_price' => $router->sale_price, 'serial_ids' => $ids]]]);

            return;
        }
        $patch = $w->things['product.patch'];
        $connector = $w->things['product.connector'];
        $this->sales->sell($cash + ['buyer_name' => $w->pick(['নিউ টেক কম্পিউটার', 'সততা ইলেকট্রনিক্স', 'মায়ের দোয়া টেলিকম']), 'buyer_mobile' => $w->mobile(790), 'paid' => 400,
            'items' => [['product_id' => $patch->id, 'quantity' => 2, 'unit_price' => 100], ['product_id' => $connector->id, 'quantity' => 5, 'unit_price' => 40]]]);
    }

    private function settleVendors(): void
    {
        foreach (['iig', 'fiberhub', 'netgear'] as $key) {
            $vendor = $this->w->things["vendor.{$key}"]->fresh();
            $amount = $key === 'iig' ? $vendor->balance : min($vendor->balance, 12000);
            if ($amount > 0) {
                $this->purchases->pay($vendor, ['date' => today()->toDateString(), 'amount' => $amount, 'method' => 'bank', 'money_account_id' => $this->w->money('bank')->id, 'reference' => 'BEFTN-'.mt_rand(10000, 99999)]);
            }
        }
    }
}
