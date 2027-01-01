<?php

namespace Tests\Feature;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\DedicatedClient;
use App\Modules\Accounts\Models\DedicatedInvoice;
use App\Modules\Accounts\Models\DedicatedInvoiceItem;
use App\Modules\Accounts\Models\VendorBill;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Vendor;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** মূসক ছক: ৬.২ বিক্রয় হিসাব পুস্তক, ৬.১ ক্রয় হিসাব পুস্তক ও ৯.১ দাখিলপত্র */
class MushakTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio/accounts/mushak';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $user = User::factory()->create()->assignRole('admin');
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');
    }

    public function test_mushak_reports_need_company_bin(): void
    {
        foreach (['sales', 'purchases', 'return'] as $report) {
            $this->getJson(self::API."/{$report}?month=2026-11")->assertStatus(409)->assertJsonPath('success', false);
        }
    }

    public function test_sales_book_skips_cancelled_bills_in_totals(): void
    {
        $this->bin();
        $this->invoice('INV-1', 1000, 50, '2026-11-05', 'active');
        $this->invoice('INV-2', 2000, 100, '2026-11-20', 'cancelled');
        $this->dedicatedInvoice('DED-1', 30000, 1500, '2026-11-30');

        $data = $this->getJson(self::API.'/sales?month=2026-11')->assertOk()->json('data');

        $this->assertSame('2026-11', $data['month']);
        $this->assertSame('009988776-0202', $data['seller']['bin']);
        $this->assertSame(['2026-11-05', '2026-11-20', '2026-11-30'], array_column($data['rows'], 'date'));
        $this->assertSame([false, true, false], array_column($data['rows'], 'cancelled'));
        $this->assertEquals([2000, 100, 2100], [$data['rows'][1]['net'], $data['rows'][1]['vat'], $data['rows'][1]['total']]);
        $this->assertSame(['Home 20', 'Internet Link'], [$data['rows'][0]['description'], $data['rows'][2]['description']]);
        $this->assertEquals([100, 'Mbps'], [$data['rows'][2]['qty'], $data['rows'][2]['unit']]);
        $this->assertEquals([1, 'সেবা'], [$data['rows'][0]['qty'], $data['rows'][0]['unit']]);
        $this->assertSame('000123456-0101', $data['rows'][2]['buyer_bin']);
        // মূসক-৬.২ ছকের ঘর: চালানপত্রের তারিখ (চালান ইস্যু না হলে ফাঁকা) ও ক্রেতার ঠিকানা
        $this->assertArrayHasKey('challan_date', $data['rows'][0]);
        $this->assertNull($data['rows'][0]['challan_date']);
        $this->assertSame(['ঢাকা', 'গাজীপুর'], [$data['rows'][0]['address'], $data['rows'][2]['address']]);
        $this->assertEquals(['net' => 31000, 'sd' => 0, 'vat' => 1550, 'total' => 32550], $data['totals']); // বাতিল বিল বাদ

        $this->assertSame([], $this->getJson(self::API.'/sales?month=2026-10')->assertOk()->json('data.rows'));
        $this->getJson(self::API.'/sales?month=2026-13')->assertStatus(422)->assertJsonValidationErrors('month');
    }

    public function test_purchase_book_and_return_net_off_rebate(): void
    {
        $this->bin();
        $this->invoice('INV-1', 10000, 500, '2026-11-05', 'active');
        $this->vendorBill(11500, 1500, '2026-11-10', 'CH-9');
        $this->vendorBill(2300, 300, '2026-10-10', 'CH-8'); // অন্য মাস

        $purchases = $this->getJson(self::API.'/purchases?month=2026-11')->assertOk()->json('data');
        $this->assertCount(1, $purchases['rows']);
        $this->assertSame(['CH-9', 'Summit', '004123456789'], [$purchases['rows'][0]['challan_no'], $purchases['rows'][0]['supplier'], $purchases['rows'][0]['supplier_bin']]);
        $this->assertEquals([10000, 1500, 11500, 1500], [$purchases['rows'][0]['net'], $purchases['rows'][0]['vat'], $purchases['rows'][0]['total'], $purchases['rows'][0]['rebate']]);
        // মূসক-৬.১ ছকের ঘর: চালানের তারিখ, ঠিকানা, পরিমাণ/একক ও সম্পূরক শুল্ক
        $this->assertSame(['2026-11-10', 'ঢাকা', 'সেবা'], [$purchases['rows'][0]['challan_date'], $purchases['rows'][0]['address'], $purchases['rows'][0]['unit']]);
        $this->assertEquals([1, 0], [$purchases['rows'][0]['qty'], $purchases['rows'][0]['sd']]);
        $this->assertEquals(['net' => 10000, 'sd' => 0, 'vat' => 1500, 'total' => 11500, 'rebate' => 1500], $purchases['totals']);

        // মূসক-৯.১ অফিসিয়াল ছক: সব অংশ ও মোট
        $return = $this->getJson(self::API.'/return?month=2026-11')->assertOk()->json('data');
        $this->assertEquals(
            ['supply_value' => 10000, 'output_vat' => 500, 'input_value' => 10000, 'rebate' => 1500],
            Arr::only($return['totals'], ['supply_value', 'output_vat', 'input_value', 'rebate']),
        );
        $this->assertEquals([0, 1300], [$return['totals']['payable'], $return['totals']['closing']]); // রেয়াত বেশি → পরের মাসে

        // মাস না দিলে চলতি মাস; ডিসেম্বরে বিক্রয়ের ভ্যাট বেশি → প্রদেয় থাকে
        $this->invoice('INV-2', 40000, 2000, '2026-12-05', 'active');
        $december = $this->getJson(self::API.'/return')->assertOk()->json('data');
        $this->assertSame('2026-12', $december['month']);
        $this->assertEquals([0, 1000, 0], [$december['totals']['rebate'], $december['totals']['payable'], $december['totals']['closing']]);
    }

    // ── সাহায্যকারী ─────────────────────────────────────

    private function bin(): void
    {
        Setting::put('company', 'bin', '009988776-0202');
    }

    private function invoice(string $number, float $net, float $vat, string $date, string $status): Invoice
    {
        $customer = Customer::firstOrCreate(['code' => 'C-1'], ['name' => 'করিম', 'mobile' => '01711000001', 'address' => 'ঢাকা']);
        $invoice = Invoice::create(['number' => $number, 'customer_id' => $customer->id, 'subtotal' => $net, 'vat' => $vat, 'total' => $net + $vat,
            'due' => $net + $vat, 'status' => $status, 'due_date' => $date, 'created_at' => $date.' 10:00:00']);
        InvoiceItem::create(['invoice_id' => $invoice->id, 'description' => 'Home 20', 'qty' => 1, 'unit_price' => $net, 'amount' => $net, 'item_type' => 'monthly']);

        return $invoice;
    }

    private function dedicatedInvoice(string $number, float $net, float $vat, string $date): DedicatedInvoice
    {
        $client = DedicatedClient::firstOrCreate(['name' => 'ABC Garments'], ['bin' => '000123456-0101', 'address' => 'গাজীপুর']);
        $invoice = DedicatedInvoice::create(['number' => $number, 'dedicated_client_id' => $client->id, 'period_start' => $date, 'period_end' => $date,
            'subtotal' => $net, 'vat_rate' => 5, 'vat' => $vat, 'total' => $net + $vat, 'due' => $net + $vat, 'issue_date' => $date, 'due_date' => $date]);
        DedicatedInvoiceItem::create(['dedicated_invoice_id' => $invoice->id, 'description' => 'Internet Link', 'mbps' => 100, 'rate' => 300, 'amount' => $net]);

        return $invoice;
    }

    private function vendorBill(float $amount, float $vat, string $date, string $challan): VendorBill
    {
        $vendor = Vendor::firstOrCreate(['name' => 'Summit'], ['type' => 'bandwidth', 'bin' => '004123456789', 'address' => 'ঢাকা']);

        return VendorBill::create(['vendor_id' => $vendor->id, 'account_id' => Account::where('type', 'expense')->firstOrFail()->id,
            'date' => $date, 'amount' => $amount, 'vat_amount' => $vat, 'supplier_challan_no' => $challan, 'note' => 'Upstream ব্যান্ডউইথ']);
    }
}
