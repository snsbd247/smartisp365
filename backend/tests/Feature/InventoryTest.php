<?php

namespace Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Inventory\Models\CustomerDevice;
use App\Modules\Inventory\Models\InventorySerial;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductSale;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Vendor;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Notification\Models\Alert;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** ধাপ ৬: ইনভেন্টরি — প্রোডাক্ট, পারচেজ ও সাপ্লায়ার, স্টক ও সিরিয়াল, টেকনিশিয়ান, ইনস্টলেশন, ভাড়া, বিক্রি, ফেরত, রিপোর্ট, অনুমতি */
class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private Branch $branch;

    private Area $area;

    private Package $package;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $zone = Zone::create(['branch_id' => $this->branch->id, 'name' => 'উত্তরা']);
        $this->area = Area::create(['zone_id' => $zone->id, 'name' => 'সেক্টর ১০']);
        $this->package = Package::create(['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000,
            'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        $this->admin = $this->actingAsRole('admin');
    }

    // ── সাহায্যকারী ─────────────────────────────────────

    private function actingAsRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->as($user);

        return $user;
    }

    private function as(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function customer(string $name, string $mobile): Customer
    {
        $this->as($this->admin);
        $id = $this->postJson(self::API.'/customers', ['name' => $name, 'mobile' => $mobile, 'address' => 'ঢাকা', 'branch_id' => $this->branch->id,
            'zone_id' => $this->area->zone_id, 'area_id' => $this->area->id])->assertCreated()->json('data.id');
        $this->postJson(self::API."/customers/{$id}/services", ['package_id' => $this->package->id, 'username' => 'u'.$mobile,
            'password' => 'pppsecret', 'start_date' => today()->toDateString(), 'first_bill' => 'full'])->assertCreated();

        return Customer::findOrFail($id);
    }

    /** ক্যাটাগরি, দুটো প্রোডাক্ট (ক্যাবল মিটারে, ONU সিরিয়ালসহ), একটা গুদাম, একজন সাপ্লায়ার (শুরুর পাওনা ৫০০০) */
    private function catalog(): array
    {
        $this->as($this->admin);
        $cat = $this->postJson(self::API.'/inventory/categories', ['name' => 'ফাইবার'])->assertCreated()->json('data.id');
        $cable = $this->postJson(self::API.'/inventory/products', ['name' => 'Drop cable 2 core', 'category_id' => $cat, 'unit' => 'meter',
            'track_serial' => false, 'sale_price' => 20, 'min_stock' => 700])->assertCreated()->json('data.id');
        $onu = $this->postJson(self::API.'/inventory/products', ['name' => 'XPON ONU', 'unit' => 'box', 'track_serial' => true, 'device_type' => 'onu',
            'sale_price' => 2000])->assertCreated()->assertJsonPath('data.is_active', true)->assertJsonPath('data.unit', 'pcs')->json('data.id'); // সিরিয়ালের মাল পিস
        $store = $this->postJson(self::API.'/inventory/warehouses', ['name' => 'মূল গুদাম', 'branch_id' => $this->branch->id])->assertCreated()->json('data.id');
        $vendor = $this->postJson(self::API.'/inventory/vendors', ['name' => 'Fiber House', 'type' => 'equipment', 'opening_balance' => 5000])
            ->assertCreated()->assertJsonPath('data.balance', 5000)->json('data.id');

        return [Product::find($cable), Product::find($onu), Warehouse::find($store), Vendor::find($vendor)];
    }

    /** ONU ২টা (৳১৫০০) + ক্যাবল ৫০০ মিটার (৳১০), সব গ্রহণ */
    private function stocked(): array
    {
        [$cable, $onu, $store, $vendor] = $this->catalog();
        $this->postJson(self::API.'/inventory/purchases', ['vendor_id' => $vendor->id, 'warehouse_id' => $store->id, 'date' => today()->toDateString(), 'receive_now' => true,
            'items' => [
                ['product_id' => $onu->id, 'quantity' => 2, 'unit_price' => 1500, 'serials' => [['serial' => 'ONU-A1', 'mac' => 'aa-bb-cc-00-11-01'], ['serial' => 'ONU-A2', 'mac' => 'AABBCC001102']]],
                ['product_id' => $cable->id, 'quantity' => 500, 'unit_price' => 10],
            ]])->assertCreated();

        return [$cable->refresh(), $onu->refresh(), $store, $vendor->refresh()];
    }

    private function qty(Warehouse $w, Product $p): float
    {
        return app(StockService::class)->quantity($w, $p);
    }

    // ── টেস্ট ─────────────────────────────────────

    public function test_purchase_order_partial_receive_vendor_ledger_and_average_cost(): void
    {
        [$cable, $onu, $store, $vendor] = $this->catalog();
        $order = $this->postJson(self::API.'/inventory/purchases', ['vendor_id' => $vendor->id, 'warehouse_id' => $store->id, 'date' => today()->toDateString(),
            'vendor_bill_no' => 'FH-77', 'items' => [
                ['product_id' => $onu->id, 'quantity' => 2, 'unit_price' => 1500],
                ['product_id' => $cable->id, 'quantity' => 500, 'unit_price' => 10],
            ]])->assertCreated()->json('data.id');
        $show = $this->getJson(self::API."/inventory/purchases/{$order}")->assertOk()->assertJsonPath('data.status', 'ordered')->assertJsonPath('data.total', 8000);
        [$onuItem, $cableItem] = [$show->json('data.items.0.id'), $show->json('data.items.1.id')];

        // সিরিয়াল কম দিলে, ভুল MAC দিলে, বেশি নিলে — কিছুই হয় না
        $this->postJson(self::API."/inventory/purchases/{$order}/receive", ['items' => [['item_id' => $onuItem, 'quantity' => 2, 'serials' => [['serial' => 'S1']]]]])
            ->assertStatus(422);
        $this->postJson(self::API."/inventory/purchases/{$order}/receive", ['items' => [['item_id' => $onuItem, 'quantity' => 2,
            'serials' => [['serial' => 'S1', 'mac' => 'zz'], ['serial' => 'S2']]]]])->assertStatus(422);
        $this->postJson(self::API."/inventory/purchases/{$order}/receive", ['items' => [['item_id' => $cableItem, 'quantity' => 600]]])->assertStatus(422);
        $this->assertSame(0, StockMovement::count());

        $this->postJson(self::API."/inventory/purchases/{$order}/receive", ['items' => [
            ['item_id' => $onuItem, 'quantity' => 2, 'serials' => [['serial' => 'S1', 'mac' => 'aa:bb:cc:dd:ee:01'], ['serial' => 'S2']]],
            ['item_id' => $cableItem, 'quantity' => 300],
        ]])->assertOk()->assertJsonPath('data.status', 'partial');
        $this->assertSame(2.0, $this->qty($store, $onu));
        $this->assertSame(300.0, $this->qty($store, $cable));
        $this->assertSame('AA:BB:CC:DD:EE:01', InventorySerial::where('serial', 'S1')->value('mac'));
        $this->assertSame(11000.0, $vendor->refresh()->balance); // ৫০০০ + ৩০০০ + ৩০০০
        // অর্ডার বদলানো যায় না, একই সিরিয়াল আবার নয়
        $this->putJson(self::API."/inventory/purchases/{$order}", ['vendor_id' => $vendor->id, 'warehouse_id' => $store->id, 'date' => today()->toDateString(),
            'items' => [['product_id' => $cable->id, 'quantity' => 1, 'unit_price' => 1]]])->assertStatus(409);

        $this->postJson(self::API."/inventory/purchases/{$order}/receive", ['items' => [['item_id' => $cableItem, 'quantity' => 200]]])
            ->assertOk()->assertJsonPath('data.status', 'received');
        $this->postJson(self::API."/inventory/purchases/{$order}/receive", ['items' => [['item_id' => $cableItem, 'quantity' => 1]]])->assertStatus(409);
        $this->assertSame(13000.0, $vendor->refresh()->balance);

        // আরেকবার কেনা, অন্য দামে → গড় খরচ
        $this->postJson(self::API.'/inventory/purchases', ['vendor_id' => $vendor->id, 'warehouse_id' => $store->id, 'date' => today()->toDateString(), 'receive_now' => true,
            'items' => [['product_id' => $cable->id, 'quantity' => 100, 'unit_price' => 13]]])->assertCreated();
        $this->assertSame(10.5, $cable->refresh()->avg_cost); // (৫০০×১০ + ১০০×১৩) ÷ ৬০০
        $this->assertSame(13.0, $cable->purchase_price);

        // পেমেন্ট ও লেজার
        $this->postJson(self::API."/inventory/vendors/{$vendor->id}/payments", ['amount' => 4000, 'date' => today()->toDateString(), 'method' => 'bank', 'reference' => 'CHQ-1'])
            ->assertCreated()->assertJsonPath('data.balance', 10300);
        $ledger = $this->getJson(self::API."/inventory/vendors/{$vendor->id}/ledger")->assertOk();
        $this->assertSame(['payment', 'purchase', 'purchase', 'purchase', 'opening'], array_column($ledger->json('data'), 'type'));
        $this->assertSame(10300, $ledger->json('data.0.balance_after'));

        // না আসা অর্ডার বাতিল; কিছু এলে "বাকিটা আসবে না"
        $third = $this->postJson(self::API.'/inventory/purchases', ['vendor_id' => $vendor->id, 'warehouse_id' => $store->id, 'date' => today()->toDateString(),
            'items' => [['product_id' => $cable->id, 'quantity' => 10, 'unit_price' => 10]]])->json('data.id');
        $this->postJson(self::API."/inventory/purchases/{$third}/cancel", ['reason' => 'দাম বেশি'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(10300.0, $vendor->refresh()->balance);
    }

    public function test_low_stock_alert_adjust_damage_and_transfer_to_technician(): void
    {
        [$cable, $onu, $store] = $this->stocked();
        $this->assertTrue(Alert::active()->where('key', "stock:low:{$cable->id}")->exists()); // ৫০০ < ৭০০
        $this->getJson(self::API.'/inventory/products?filter[low]=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Drop cable 2 core');

        $this->postJson(self::API.'/inventory/stock/adjust', ['warehouse_id' => $store->id, 'note' => 'মাসের গোনা', 'items' => [['product_id' => $cable->id, 'counted' => 800]]])
            ->assertOk()->assertJsonPath('data.changed', 1);
        $this->assertFalse(Alert::active()->where('key', "stock:low:{$cable->id}")->exists());
        $this->postJson(self::API.'/inventory/stock/adjust', ['warehouse_id' => $store->id, 'note' => 'x', 'items' => [['product_id' => $onu->id, 'counted' => 5]]])
            ->assertStatus(422); // সিরিয়ালের মাল গুনে নয়

        // টেকনিশিয়ানকে দেওয়া — তার "গুদাম" নিজে তৈরি হয়
        $tech = User::factory()->create(['name' => 'রাকিব', 'branch_id' => $this->branch->id])->assignRole('technician');
        $s1 = InventorySerial::where('serial', 'ONU-A1')->value('id');
        $this->postJson(self::API.'/inventory/stock/transfer', ['from_warehouse_id' => $store->id, 'to_user_id' => $tech->id, 'items' => [
            ['product_id' => $cable->id, 'quantity' => 900],
        ]])->assertStatus(422); // আছে ৮০০
        $this->postJson(self::API.'/inventory/stock/transfer', ['from_warehouse_id' => $store->id, 'to_user_id' => $this->admin->id, 'items' => [
            ['product_id' => $cable->id, 'quantity' => 10],
        ]])->assertStatus(422); // Studio ইউজার নয়
        $this->postJson(self::API.'/inventory/stock/transfer', ['from_warehouse_id' => $store->id, 'to_user_id' => $tech->id, 'items' => [
            ['product_id' => $cable->id, 'quantity' => 150], ['product_id' => $onu->id, 'quantity' => 1, 'serial_ids' => [$s1]],
        ]])->assertOk();
        $techStore = Warehouse::where('user_id', $tech->id)->firstOrFail();
        $this->assertSame('technician', $techStore->type);
        $this->assertSame(150.0, $this->qty($techStore, $cable));
        $this->assertSame(650.0, $this->qty($store, $cable));
        $this->assertSame($techStore->id, InventorySerial::find($s1)->warehouse_id);
        $this->assertSame(['issue', 'issue'], StockMovement::where('warehouse_id', $techStore->id)->where('product_id', $cable->id)
            ->pluck('type')->merge(StockMovement::where('warehouse_id', $store->id)->where('product_id', $cable->id)->where('type', 'issue')->pluck('type'))->all());
        $this->assertTrue(Alert::active()->where('key', "stock:low:{$cable->id}")->exists()); // গুদামে ৬৫০, টেকনিশিয়ানেরটা ধরা হয় না

        // নষ্ট
        $this->postJson(self::API.'/inventory/stock/damage', ['warehouse_id' => $store->id, 'note' => 'ইঁদুরে কেটেছে', 'items' => [['product_id' => $cable->id, 'quantity' => 50]]])->assertOk();
        $this->assertSame(600.0, $this->qty($store, $cable));
        $this->getJson(self::API.'/inventory/movements?filter[type]=damage')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.quantity', -50);

        // স্টক ও টেকনিশিয়ানের রিপোর্ট
        $stock = $this->getJson(self::API.'/inventory/reports/stock')->assertOk();
        $row = collect($stock->json('data.rows'))->firstWhere('product', 'Drop cable 2 core');
        $this->assertSame([600, 150, 750], [$row['store_qty'], $row['technician_qty'], $row['total_qty']]);
        $this->getJson(self::API.'/inventory/reports/technicians')->assertOk()->assertJsonPath('data.rows.0.technician', 'রাকিব');
        $this->get(self::API.'/inventory/reports/stock/export')->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->getJson(self::API.'/inventory/summary')->assertOk()->assertJsonPath('data.low_count', 1);
    }

    public function test_technician_installs_from_own_stock_and_rent_goes_to_monthly_bill(): void
    {
        [$cable, $onu, $store] = $this->stocked();
        $tech = User::factory()->create(['branch_id' => $this->branch->id])->assignRole('technician');
        $s1 = InventorySerial::where('serial', 'ONU-A1')->value('id');
        $this->postJson(self::API.'/inventory/stock/transfer', ['from_warehouse_id' => $store->id, 'to_user_id' => $tech->id, 'items' => [
            ['product_id' => $cable->id, 'quantity' => 100], ['product_id' => $onu->id, 'quantity' => 1, 'serial_ids' => [$s1]],
        ]])->assertOk();
        $karim = $this->customer('করিম', '01711000001');
        $service = CustomerService::where('customer_id', $karim->id)->firstOrFail();

        $this->as($tech);
        $this->getJson('/api/v1/staff/inventory')->assertOk()->assertJsonCount(2, 'data.items')->assertJsonPath('data.serials.0.serial', 'ONU-A1');
        $this->postJson('/api/v1/staff/inventory/install', ['customer_id' => $karim->id, 'customer_service_id' => $service->id, 'ownership' => 'rent', 'monthly_rent' => 100,
            'items' => [['product_id' => $cable->id, 'quantity' => 35.5], ['product_id' => $onu->id, 'quantity' => 1, 'serial_ids' => [InventorySerial::where('serial', 'ONU-A2')->value('id')]]]])
            ->assertStatus(422); // ONU-A2 গুদামে, টেকনিশিয়ানের কাছে নয়
        $this->postJson('/api/v1/staff/inventory/install', ['customer_id' => $karim->id, 'customer_service_id' => $service->id, 'ownership' => 'rent', 'monthly_rent' => 100,
            'items' => [['product_id' => $cable->id, 'quantity' => 35.5], ['product_id' => $onu->id, 'quantity' => 1, 'serial_ids' => [$s1]]]])
            ->assertCreated()->assertJsonPath('data.devices', 1);
        $techStore = Warehouse::where('user_id', $tech->id)->firstOrFail();
        $this->assertSame(64.5, $this->qty($techStore, $cable));
        $serial = InventorySerial::find($s1);
        $this->assertSame(['installed', $karim->id, null], [$serial->status, $serial->customer_id, $serial->warehouse_id]);
        $device = CustomerDevice::where('customer_id', $karim->id)->firstOrFail();
        $this->assertSame(['rent', 100.0, $tech->id], [$device->ownership, $device->monthly_rent, $device->installed_by]);

        // প্রোফাইলের ট্যাব
        $this->as($this->admin);
        $tab = $this->getJson(self::API."/customers/{$karim->id}/inventory")->assertOk();
        $this->assertSame('ONU-A1', $tab->json('data.devices.0.serial.serial'));
        $this->assertCount(2, $tab->json('data.usage'));

        // পরের মাসের বিলে ভাড়া
        $billing = app(BillingService::class);
        $billing->pay($karim, 1000, 'cash', $this->admin->id);
        $invoice = $billing->nextInvoice($service->refresh(), true);
        $this->assertEqualsCanonicalizing(['monthly', 'rent'], $invoice->items->pluck('item_type')->all());
        $this->assertSame(1100.0, $invoice->total);

        // ফেরত (ভালো) → গুদামে আবার ব্যবহারযোগ্য; আর ভাড়া নয়
        $this->postJson(self::API."/inventory/devices/{$device->id}/return", ['warehouse_id' => $store->id, 'damaged' => false, 'note' => 'লাইন বন্ধ'])->assertOk();
        $this->assertSame(['in_stock', $store->id], [$serial->refresh()->status, $serial->warehouse_id]);
        $this->assertSame('returned', $device->refresh()->status);
        $this->postJson(self::API."/inventory/devices/{$device->id}/return", ['warehouse_id' => $store->id, 'damaged' => false])->assertStatus(409);
        $this->assertSame([], (fn () => $this->rentItems($service))->call($billing));
    }

    public function test_sale_to_customer_adds_due_to_bill_and_cancel_restores_stock(): void
    {
        [$cable, $onu, $store] = $this->stocked();
        $karim = $this->customer('করিম', '01711000001');
        $before = (float) $karim->refresh()->balance;
        $s2 = InventorySerial::where('serial', 'ONU-A2')->value('id');

        // বাইরের ক্রেতা বাকি রাখতে পারেন না
        $this->postJson(self::API.'/inventory/sales', ['buyer_name' => 'রহিম', 'warehouse_id' => $store->id, 'date' => today()->toDateString(), 'paid' => 10,
            'items' => [['product_id' => $cable->id, 'quantity' => 5, 'unit_price' => 20]]])->assertStatus(422);
        $walkIn = $this->postJson(self::API.'/inventory/sales', ['buyer_name' => 'রহিম', 'warehouse_id' => $store->id, 'date' => today()->toDateString(), 'paid' => 100,
            'method' => 'cash', 'items' => [['product_id' => $cable->id, 'quantity' => 5, 'unit_price' => 20]]])->assertCreated()->json('data.id');
        $this->assertNull(ProductSale::find($walkIn)->invoice_id);

        $sale = $this->postJson(self::API.'/inventory/sales', ['customer_id' => $karim->id, 'warehouse_id' => $store->id, 'date' => today()->toDateString(),
            'discount' => 100, 'paid' => 1000, 'method' => 'cash', 'items' => [
                ['product_id' => $onu->id, 'quantity' => 1, 'unit_price' => 2000, 'serial_ids' => [$s2]],
                ['product_id' => $cable->id, 'quantity' => 10, 'unit_price' => 20],
            ]])->assertCreated()->json('data.id');
        $model = ProductSale::with('invoice.items')->find($sale);
        $this->assertSame([2200.0, 2100.0, 1100.0], [$model->subtotal, $model->total, $model->due]);
        $this->assertSame('product', $model->invoice->items->first()->item_type);
        $this->assertSame(1600.0, $model->cost_total); // ১৫০০ + ১০ × ১০
        $this->assertSame($before + 1100, (float) $karim->refresh()->balance);
        $this->assertSame('sold', InventorySerial::find($s2)->status);
        $device = CustomerDevice::where('product_sale_id', $sale)->firstOrFail();
        $this->assertSame('sold', $device->ownership);
        $this->postJson(self::API."/inventory/devices/{$device->id}/return", ['warehouse_id' => $store->id, 'damaged' => false])->assertStatus(409);
        $this->postJson(self::API."/inventory/devices/{$device->id}/lost", ['note' => 'x'])->assertStatus(409); // বিক্রি করা ডিভাইস কাস্টমারের
        $rahim = $this->customer('রহিম', '01711000002');
        $this->postJson(self::API.'/inventory/sales', ['customer_id' => $karim->id, 'customer_service_id' => CustomerService::where('customer_id', $rahim->id)->value('id'),
            'warehouse_id' => $store->id, 'date' => today()->toDateString(), 'paid' => 0, 'items' => [['product_id' => $cable->id, 'quantity' => 1, 'unit_price' => 20]]])
            ->assertStatus(422)->assertJsonValidationErrors('customer_service_id'); // অন্যের কানেকশন
        $this->getJson(self::API.'/audit-logs?filter[type]=product_sale')->assertOk()->assertJsonPath('data.0.subject', $model->sale_no);
        $this->getJson(self::API.'/inventory/reports/sales')->assertOk()->assertJsonPath('data.totals.profit', 550); // (২১০০ − ১৬০০) + (১০০ − ৫০)

        // বিক্রি বাতিল → বিল বাতিল, মাল ফেরত
        $this->postJson(self::API."/inventory/sales/{$sale}/cancel", ['reason' => 'ভুল এন্ট্রি'])->assertOk();
        $this->assertSame('cancelled', Invoice::find($model->invoice_id)->status);
        $this->assertSame($before, (float) $karim->refresh()->balance);
        $this->assertSame(['in_stock', $store->id], [InventorySerial::find($s2)->status, InventorySerial::find($s2)->warehouse_id]);
        $this->assertSame(495.0, $this->qty($store, $cable)); // ৫০০ − ৫ (বাইরের ক্রেতা)
        $this->assertSame('returned', $device->refresh()->status);
        $this->postJson(self::API."/inventory/sales/{$sale}/cancel", ['reason' => 'আবার'])->assertStatus(409);

        // বিলে টাকা জমা হলে বাতিল হয় না
        $again = $this->postJson(self::API.'/inventory/sales', ['customer_id' => $karim->id, 'warehouse_id' => $store->id, 'date' => today()->toDateString(), 'paid' => 0,
            'items' => [['product_id' => $cable->id, 'quantity' => 10, 'unit_price' => 20]]])->assertCreated()->json('data.id');
        app(BillingService::class)->pay($karim->refresh(), (float) $karim->balance, 'cash', $this->admin->id);
        $this->postJson(self::API."/inventory/sales/{$again}/cancel", ['reason' => 'x'])->assertStatus(409);
    }

    public function test_record_existing_device_damaged_return_lost_and_opening_stock(): void
    {
        [$cable, $onu, $store] = $this->catalog();
        $this->postJson(self::API.'/inventory/stock/opening', ['warehouse_id' => $store->id, 'items' => [
            ['product_id' => $onu->id, 'quantity' => 1, 'unit_cost' => 1400, 'serials' => [['serial' => 'OLD-1']]],
            ['product_id' => $cable->id, 'quantity' => 1000, 'unit_cost' => 9],
        ]])->assertCreated();
        $this->assertSame(9.0, $cable->refresh()->avg_cost);
        $karim = $this->customer('করিম', '01711000001');

        // পুরোনো কাস্টমারের ONU লিখে রাখা (স্টক থেকে নয়)
        $this->postJson(self::API."/customers/{$karim->id}/devices", ['product_id' => $onu->id, 'serial' => 'OLD-1'])->assertStatus(422); // স্টকে আছে
        $this->postJson(self::API."/customers/{$karim->id}/devices", ['product_id' => $cable->id, 'serial' => 'X'])->assertStatus(422);
        $id = $this->postJson(self::API."/customers/{$karim->id}/devices", ['product_id' => $onu->id, 'serial' => 'HOME-99', 'mac' => '001122334455', 'deposit' => 500])
            ->assertCreated()->assertJsonPath('data.serial.mac', '00:11:22:33:44:55')->json('data.id');
        $this->assertSame(500.0, CustomerDevice::find($id)->deposit);

        // নষ্ট অবস্থায় ফেরত → গুদামে এসে নষ্টের হিসাবে, স্টক বাড়ে না
        $this->postJson(self::API."/inventory/devices/{$id}/return", ['warehouse_id' => $store->id, 'damaged' => true, 'refund_deposit' => true])->assertOk();
        $this->assertSame(1.0, $this->qty($store, $onu));
        $this->assertSame('damaged', InventorySerial::where('serial', 'HOME-99')->value('status'));
        $this->assertTrue(CustomerDevice::find($id)->deposit_refunded);

        // স্টক থেকে বসানো ও হারানো; বন্ধ কাস্টমারের কাছে ডিভাইস
        $this->postJson(self::API.'/inventory/stock/install', ['customer_id' => $karim->id, 'warehouse_id' => $store->id, 'deposit' => 300, 'deposit_to_bill' => true,
            'items' => [['product_id' => $onu->id, 'quantity' => 1, 'serial_ids' => [InventorySerial::where('serial', 'OLD-1')->value('id')]]]])->assertCreated();
        $this->assertTrue(Invoice::where('customer_id', $karim->id)->whereHas('items', fn ($q) => $q->where('item_type', 'deposit')->where('amount', 300))->exists());
        $karim->forceFill(['status' => 'left'])->saveQuietly();
        $this->getJson(self::API.'/inventory/devices?filter[left]=1&filter[status]=installed')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::API."/customers/{$karim->id}/inventory")->assertOk()->assertJsonPath('data.pending_return', 1);
        $installed = CustomerDevice::where('customer_id', $karim->id)->where('status', 'installed')->value('id');
        $this->postJson(self::API."/inventory/devices/{$installed}/lost", ['note' => 'কাস্টমার ফেরত দেননি'])->assertOk();
        $this->assertSame('lost', InventorySerial::where('serial', 'OLD-1')->value('status'));
    }

    public function test_permissions_and_branch_scope(): void
    {
        [$cable, , $store] = $this->catalog();
        $this->actingAsRole('support');
        $this->getJson(self::API.'/inventory/products')->assertOk();
        $this->postJson(self::API.'/inventory/products', ['name' => 'X', 'unit' => 'pcs', 'track_serial' => false, 'sale_price' => 1])->assertForbidden();
        $this->actingAsRole('accountant');
        $this->postJson(self::API.'/inventory/vendors', ['name' => 'Link3', 'type' => 'bandwidth'])->assertCreated();

        // অন্য ব্রাঞ্চের ইউজার এই গুদাম দেখেন না, ব্যবহার করতে পারেন না
        $other = Branch::create(['code' => 'CTG', 'name' => 'Chattogram']);
        $this->actingAsRole('manager', ['branch_id' => $other->id]);
        $this->getJson(self::API.'/inventory/warehouses')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson(self::API.'/inventory/stock/opening', ['warehouse_id' => $store->id, 'items' => [['product_id' => $cable->id, 'quantity' => 1, 'unit_cost' => 1]]])
            ->assertStatus(422);
        $own = $this->postJson(self::API.'/inventory/warehouses', ['name' => 'চট্টগ্রাম গুদাম', 'branch_id' => $this->branch->id])->assertCreated();
        $this->assertSame($other->id, $own->json('data.branch_id')); // নিজের ব্রাঞ্চেই

        // কাস্টমার দেখার অনুমতি থাকলেও ইনভেন্টরির অনুমতি না থাকলে প্রোফাইলের ট্যাব নয়
        $this->actingAsRole('log_officer');
        $this->getJson(self::API.'/inventory/products')->assertForbidden();
        // স্টাফ অ্যাপে মাল না থাকলে
        $this->actingAsRole('collector');
        $this->getJson('/api/v1/staff/inventory')->assertOk()->assertJsonCount(0, 'data.items');
    }
}
