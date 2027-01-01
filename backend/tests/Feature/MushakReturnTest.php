<?php

namespace Tests\Feature;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\DedicatedClient;
use App\Modules\Accounts\Models\DedicatedInvoice;
use App\Modules\Accounts\Models\DedicatedInvoiceItem;
use App\Modules\Accounts\Models\VendorBill;
use App\Modules\Accounts\Services\MushakReturn;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Core\Models\Setting;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** মূসক-৯.১ অফিসিয়াল ছক: অংশ-১ থেকে ৯, সারি ১-৬৪ */
class MushakReturnTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('company', 'bin', '009988776-0202');
        Setting::put('company', 'name', 'Smart ISP');
    }

    public function test_form_keeps_every_official_row_in_order(): void
    {
        $data = $this->build('2026-11');

        $this->assertSame('2026-11', $data['month']);
        $this->assertSame(range(1, 9), array_column($data['part3']['rows'], 'note'));
        $this->assertSame(range(10, 24), array_column($data['part4']['rows'], 'note'));
        $this->assertSame(range(25, 29), array_column($data['part5']['rows'], 'note'));
        $this->assertSame(range(30, 35), array_column($data['part6']['rows'], 'note'));
        $this->assertSame(range(36, 52), array_column($data['part7']['rows'], 'note'));
        $this->assertSame(range(53, 62), array_column($data['part8']['rows'], 'note'));
        $this->assertSame([63, 64], array_column($data['part9']['rows'], 'note'));

        // অংশ-১: করদাতার তথ্য সেটিংস থেকে
        $this->assertSame('009988776-0202', $data['part1']['rows'][0]['text']);
        $this->assertSame('Smart ISP', $data['part1']['rows'][1]['text']);

        // কোনো কার্যক্রম নেই → অংশ-২ এ 'না', আর সব অঙ্ক ০
        $this->assertFalse($data['part2']['rows'][1]['flag']);
        $this->assertEqualsWithDelta(0, $this->row($data['part3'], 9)['vat'], 0.001);
        $this->assertEqualsWithDelta(0, $this->row($data['part9'], 63)['amount'], 0.001);
        $this->assertSame('১/১১৩৩/অপারেশনাল কোড/০৩১১', $this->row($data['part8'], 53)['code']);
    }

    public function test_service_sales_land_on_the_rate_based_rows(): void
    {
        $this->invoice('INV-1', 10000, 500, '2026-11-05');   // ৫% → সারি ৭
        $this->invoice('INV-2', 20000, 3000, '2026-11-08');  // ১৫% → সারি ৪
        $this->invoice('INV-3', 5000, 0, '2026-11-09');      // ০% → সারি ৩
        $this->invoice('INV-X', 90000, 9000, '2026-11-10', 'cancelled'); // বাতিল → বাদ
        $this->dedicatedInvoice('DED-1', 30000, 1500, '2026-11-20'); // ৫% → সারি ৭

        $data = $this->build('2026-11');

        $this->assertEqualsWithDelta([5000, 0], [$this->row($data['part3'], 3)['value'], $this->row($data['part3'], 3)['vat']], 0.001);
        $this->assertEqualsWithDelta([20000, 3000], [$this->row($data['part3'], 4)['value'], $this->row($data['part3'], 4)['vat']], 0.001);
        $this->assertEqualsWithDelta([40000, 2000], [$this->row($data['part3'], 7)['value'], $this->row($data['part3'], 7)['vat']], 0.001);
        $this->assertEqualsWithDelta([0, 0], [$this->row($data['part3'], 1)['value'], $this->row($data['part3'], 5)['vat']], 0.001);

        // সারি ৯: মোট বিক্রয়মূল্য ও মোট প্রদেয় কর (বাতিল ছাড়া)
        $this->assertEqualsWithDelta([65000, 5000, 0], [$this->row($data['part3'], 9)['value'], $this->row($data['part3'], 9)['vat'], $this->row($data['part3'], 9)['sd']], 0.001);
        $this->assertTrue($data['part2']['rows'][1]['flag']);
    }

    public function test_net_tax_rebate_and_closing_balance(): void
    {
        $this->invoice('INV-1', 100000, 5000, '2026-11-05');
        $this->vendorBill(11500, 1500, '2026-11-10', 'CH-9');   // ১৫% → সারি ১৪
        $this->vendorBill(10500, 500, '2026-11-12', 'CH-10');   // ৫% → সারি ১৬

        $data = $this->build('2026-11');

        $this->assertEqualsWithDelta([10000, 1500], [$this->row($data['part4'], 14)['value'], $this->row($data['part4'], 14)['vat']], 0.001);
        $this->assertEqualsWithDelta([10000, 500], [$this->row($data['part4'], 16)['value'], $this->row($data['part4'], 16)['vat']], 0.001);
        $this->assertEqualsWithDelta(2000, $this->row($data['part4'], 24)['vat'], 0.001); // মোট রেয়াত

        $this->assertEqualsWithDelta(0, $this->row($data['part5'], 29)['amount'], 0.001);
        $this->assertEqualsWithDelta(0, $this->row($data['part6'], 35)['amount'], 0.001);
        $this->assertEqualsWithDelta(3000, $this->row($data['part7'], 36)['amount'], 0.001); // ৫০০০ - ২০০০
        $this->assertEqualsWithDelta(3000, $this->row($data['part7'], 37)['amount'], 0.001);
        $this->assertEqualsWithDelta(3000, $this->row($data['part8'], 53)['amount'], 0.001); // ট্রেজারী জমা
        $this->assertEqualsWithDelta(0, $this->row($data['part9'], 63)['amount'], 0.001);
        $this->assertEqualsWithDelta(3000, $data['totals']['payable'], 0.001);
    }

    public function test_extra_rebate_carries_forward_to_the_next_period(): void
    {
        // নভেম্বর: রেয়াত বেশি → সমাপনী জের ৫০০০
        $this->invoice('INV-1', 20000, 1000, '2026-11-05');
        $this->vendorBill(46000, 6000, '2026-11-10', 'CH-9');

        $november = $this->build('2026-11');
        $this->assertEqualsWithDelta(-5000, $this->row($november['part7'], 36)['amount'], 0.001);
        $this->assertEqualsWithDelta(5000, $this->row($november['part9'], 63)['amount'], 0.001);
        $this->assertEqualsWithDelta(0, $this->row($november['part8'], 53)['amount'], 0.001);

        // ডিসেম্বর: সারি ৫১ এ গত মাসের জের, তাই প্রদেয় কমে
        $this->invoice('INV-2', 160000, 8000, '2026-12-05');
        $december = $this->build('2026-12');
        $this->assertEqualsWithDelta(5000, $this->row($december['part7'], 51)['amount'], 0.001);
        $this->assertEqualsWithDelta(8000, $this->row($december['part7'], 36)['amount'], 0.001);
        $this->assertEqualsWithDelta(3000, $this->row($december['part7'], 37)['amount'], 0.001);
        $this->assertEqualsWithDelta(3000, $december['totals']['payable'], 0.001);
    }

    // ── সাহায্যকারী ─────────────────────────────────────

    private function build(string $month): array
    {
        return app(MushakReturn::class)->build($month);
    }

    private function row(array $part, int $note): ?array
    {
        foreach ($part['rows'] as $row) {
            if ($row['note'] === $note) {
                return $row;
            }
        }

        return null;
    }

    private function invoice(string $number, float $net, float $vat, string $date, string $status = 'active'): void
    {
        $customer = Customer::firstOrCreate(['code' => 'C-1'], ['name' => 'করিম', 'mobile' => '01711000001', 'address' => 'ঢাকা']);
        $invoice = Invoice::create(['number' => $number, 'customer_id' => $customer->id, 'subtotal' => $net, 'vat' => $vat, 'total' => $net + $vat,
            'due' => $net + $vat, 'status' => $status, 'due_date' => $date, 'created_at' => $date.' 10:00:00']);
        InvoiceItem::create(['invoice_id' => $invoice->id, 'description' => 'Home 20', 'qty' => 1, 'unit_price' => $net, 'amount' => $net, 'item_type' => 'monthly']);
    }

    private function dedicatedInvoice(string $number, float $net, float $vat, string $date): void
    {
        $client = DedicatedClient::firstOrCreate(['name' => 'ABC Garments'], ['bin' => '000123456-0101', 'address' => 'গাজীপুর']);
        $invoice = DedicatedInvoice::create(['number' => $number, 'dedicated_client_id' => $client->id, 'period_start' => $date, 'period_end' => $date,
            'subtotal' => $net, 'vat_rate' => 5, 'vat' => $vat, 'total' => $net + $vat, 'due' => $net + $vat, 'issue_date' => $date, 'due_date' => $date]);
        DedicatedInvoiceItem::create(['dedicated_invoice_id' => $invoice->id, 'description' => 'Internet Link', 'mbps' => 100, 'rate' => 300, 'amount' => $net]);
    }

    private function vendorBill(float $amount, float $vat, string $date, string $challan): void
    {
        $vendor = Vendor::firstOrCreate(['name' => 'Summit'], ['type' => 'bandwidth', 'bin' => '004123456789', 'address' => 'ঢাকা']);
        VendorBill::create(['vendor_id' => $vendor->id, 'account_id' => Account::where('type', 'expense')->firstOrFail()->id,
            'date' => $date, 'amount' => $amount, 'vat_amount' => $vat, 'supplier_challan_no' => $challan, 'note' => 'Upstream ব্যান্ডউইথ']);
    }
}
