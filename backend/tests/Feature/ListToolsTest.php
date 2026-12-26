<?php

namespace Tests\Feature;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\BillLink;
use App\Modules\Cms\Models\CmsBanner;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\TrashItem;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Services\Trash;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Customer\Models\Reseller;
use App\Modules\Hrm\Models\Employee;
use App\Modules\Hrm\Models\Holiday;
use App\Modules\Inventory\Models\Product;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Models\SmsBatch;
use App\Modules\Notification\Models\SmsTemplate;
use App\Modules\Package\Models\Package;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** রিসাইকেল বিন, বিলের লিংক, তালিকার Excel, বাছা কাস্টমারে SMS, কর্মচারীর ছবি */
class ListToolsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    private Branch $branch;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        $this->branch = Branch::create(['code' => 'HQ', 'name' => 'Head Office']);
        $this->package = Package::create(['name' => 'Home 20', 'connection_type' => 'pppoe', 'download_kbps' => 20000, 'upload_kbps' => 20000, 'price' => 1000, 'validity' => 1, 'validity_unit' => 'month', 'status' => 'active']);
        $this->as('super_admin');
    }

    private function as(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes)->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function customer(string $name = 'Karim', string $mobile = '01711111111', string $firstBill = 'none'): Customer
    {
        $id = $this->postJson(self::API.'/customers', ['name' => $name, 'mobile' => $mobile, 'address' => 'Uttara', 'branch_id' => $this->branch->id])->assertCreated()->json('data.id');
        $this->postJson(self::API."/customers/{$id}/services", ['package_id' => $this->package->id, 'username' => 'u'.$id, 'password' => 'pppsecret', 'start_date' => today()->toDateString(), 'expiry_date' => today()->addMonth()->toDateString(), 'first_bill' => $firstBill])->assertCreated();

        return Customer::findOrFail($id);
    }

    private function restore(string $type, int $modelId)
    {
        return $this->postJson(self::API.'/trash/'.TrashItem::where(['type' => $type, 'model_id' => $modelId])->sole()->id.'/restore');
    }

    public function test_customer_comes_back_with_connections_and_code(): void
    {
        $customer = $this->customer();
        $service = $customer->services()->sole();
        $this->deleteJson(self::API."/customers/{$customer->id}")->assertOk();
        $this->assertSame(1, TrashItem::count()); // কানেকশন কাস্টমারের সাথেই, আলাদা নয়
        $this->assertStringNotContainsString('Uttara', TrashItem::sole()->getRawOriginal('data')); // এনক্রিপ্টেড
        $list = $this->getJson(self::API.'/trash?filter[type]=customer&filter[search]=Kar')->assertOk()->assertJsonCount(1, 'data');
        $this->assertStringContainsString($customer->code, $list->json('data.0.label'));
        $this->assertArrayNotHasKey('data', $list->json('data.0'));

        $this->restore('customer', $customer->id)->assertOk();
        $this->assertSame($customer->code, Customer::findOrFail($customer->id)->code);
        $this->assertSame($service->username, CustomerService::findOrFail($service->id)->username);
        $this->assertSame(0, TrashItem::count());
        $this->assertTrue(AuditLog::where('action', 'restored')->exists());

        // একই প্রসেসে আবার মুছলেও বিনে যায়
        $this->deleteJson(self::API."/customers/{$customer->id}")->assertOk();
        $this->assertSame(1, TrashItem::count());
    }

    public function test_service_restore_when_username_is_taken_or_customer_is_gone(): void
    {
        $customer = $this->customer();
        $service = $customer->services()->sole();
        $this->deleteJson(self::API."/services/{$service->id}")->assertOk();
        $other = $this->customer('Rahim', '01711111112')->services()->sole();
        $other->update(['username' => $service->username]);
        $this->assertStringContainsString('ইউজারনেম', $this->restore('service', $service->id)->assertOk()->json('message'));
        $this->assertNull($service->fresh()->username);
        $this->assertFalse($service->fresh()->trashed());

        $this->deleteJson(self::API."/services/{$service->id}")->assertOk();
        $this->deleteJson(self::API."/customers/{$customer->id}")->assertOk();
        $this->restore('service', $service->id)->assertStatus(409);
        $this->restore('customer', $customer->id)->assertOk();
        $this->assertTrue(CustomerService::withTrashed()->find($service->id)->trashed()); // আগে আলাদা মোছা, তাই আলাদাই থাকে
        $this->restore('service', $service->id)->assertOk();
    }

    public function test_user_employee_and_hard_deleted_rows(): void
    {
        $seller = User::factory()->create(['mobile' => '01700000009', 'email' => 's@example.com'])->assignRole('reseller');
        $reseller = Reseller::create(['user_id' => $seller->id, 'name' => 'R', 'mobile' => '01700000009', 'commission_type' => 'percent', 'commission_value' => 5, 'credit_limit' => 0, 'status' => 'active']);
        $this->deleteJson(self::API."/users/{$seller->id}")->assertOk();
        $this->restore('user', $seller->id)->assertOk();
        $this->assertSame(['01700000009', 's@example.com'], [$seller->fresh()->mobile, $seller->fresh()->email]);
        $this->assertTrue($seller->fresh()->hasRole('reseller'));
        $this->assertFalse($reseller->fresh()->trashed());

        $this->deleteJson(self::API."/users/{$seller->id}")->assertOk();
        User::factory()->create(['mobile' => '01700000009']);
        $this->restore('user', $seller->id)->assertStatus(409);
        $this->assertTrue(User::withTrashed()->find($seller->id)->trashed());

        $employee = Employee::create(['name' => 'E', 'code' => 'EMP-1', 'join_date' => '2026-01-01', 'status' => 'active', 'nid_number' => '1234567890']);
        $this->deleteJson(self::API."/hrm/employees/{$employee->id}")->assertOk();
        $this->restore('employee', $employee->id)->assertOk();
        $this->assertSame(['EMP-1', '1234567890'], [$employee->fresh()->code, $employee->fresh()->nid_number]);

        $holiday = Holiday::create(['date' => '2026-12-16', 'name' => 'বিজয় দিবস']);
        $this->deleteJson(self::API."/hrm/holidays/{$holiday->id}")->assertOk();
        $this->restore('holiday', $holiday->id)->assertOk();
        $this->assertSame('বিজয় দিবস', $holiday->fresh()->name);
    }

    public function test_bin_respects_permissions_and_branch(): void
    {
        $b = Branch::create(['code' => 'B', 'name' => 'B']);
        $zones = [Zone::create(['branch_id' => $this->branch->id, 'name' => 'ZA', 'code' => 'ZA']), Zone::create(['branch_id' => $b->id, 'name' => 'ZB', 'code' => 'ZB'])];
        foreach ($zones as $zone) {
            $this->deleteJson(self::API."/zones/{$zone->id}")->assertOk();
        }
        $boss = User::factory()->create()->assignRole('super_admin');
        $this->deleteJson(self::API."/users/{$boss->id}")->assertOk();
        $this->assertSame(3, TrashItem::count());

        $this->as('admin', ['branch_id' => $this->branch->id]);
        $this->getJson(self::API.'/trash')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.label', 'ZA');
        $other = TrashItem::where('label', 'ZB')->sole();
        $this->postJson(self::API."/trash/{$other->id}/restore")->assertNotFound();
        $this->deleteJson(self::API."/trash/{$other->id}")->assertNotFound();

        $this->as('admin');
        $this->restore('user', $boss->id)->assertForbidden();
        $this->assertTrue(User::withTrashed()->find($boss->id)->trashed());

        $this->as('support');
        $this->getJson(self::API.'/trash')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_forget_and_prune_remove_files_and_non_studio_deletes_are_ignored(): void
    {
        Storage::disk('local')->put('cms/x.jpg', 'x');
        $banner = CmsBanner::create(['title' => 'T', 'image' => 'x.jpg', 'is_active' => true]);
        $this->deleteJson(self::API."/cms/banners/{$banner->id}")->assertOk();
        Storage::disk('local')->assertExists('cms/x.jpg');
        $this->deleteJson(self::API.'/trash/'.TrashItem::sole()->id)->assertOk();
        Storage::disk('local')->assertMissing('cms/x.jpg');
        $this->assertSame(0, TrashItem::count());

        $product = Product::create(['name' => 'ONU']);
        $this->deleteJson(self::API."/inventory/products/{$product->id}")->assertOk();
        $this->travel(Trash::DAYS - 1)->days();
        $this->artisan('trash:prune')->assertSuccessful();
        $this->assertSame(1, TrashItem::count());
        $this->travel(2)->days();
        $this->artisan('trash:prune')->assertSuccessful();
        $this->assertSame(0, TrashItem::count());

        $this->app['auth']->forgetGuards();
        Product::create(['name' => 'Cable'])->delete();
        $this->assertSame(0, TrashItem::count());
    }

    public function test_bill_and_receipt_links(): void
    {
        $customer = $this->customer(firstBill: 'full');
        $invoice = Invoice::sole();
        $share = $this->postJson(self::API."/billing/share/invoice/{$invoice->id}", ['via' => 'whatsapp'])->assertOk();
        $this->assertStringStartsWith('https://wa.me/8801711111111?text=', $share->json('data.whatsapp'));
        $this->assertStringContainsString($share->json('data.url'), $share->json('data.text'));
        $this->assertSame(0, NotificationLog::where('template_key', 'bill_link')->count());
        $token = basename($share->json('data.url'));

        $this->postJson(self::API."/customers/{$customer->id}/payments", ['amount' => 400, 'method' => 'cash'])->assertCreated();
        $payment = Payment::sole();
        $this->postJson(self::API."/billing/share/payment/{$payment->id}", ['via' => 'sms'])->assertOk();
        $log = NotificationLog::where('template_key', 'receipt_link')->sole();
        $this->assertStringContainsString(BillLink::url($payment), $log->body);
        $this->assertStringContainsString('৳400', $log->body);

        SmsTemplate::where('key', 'receipt_link')->update(['is_active' => false]);
        $this->postJson(self::API."/billing/share/payment/{$payment->id}", ['via' => 'sms'])->assertStatus(409);
        $this->as('support'); // SMS পাঠানোর অনুমতি নেই
        $this->postJson(self::API."/billing/share/invoice/{$invoice->id}", ['via' => 'sms'])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $bill = $this->getJson("/api/v1/public/bills/{$token}")->assertOk()->assertJsonPath('data.type', 'invoice')->assertJsonPath('data.doc.due', 600)
            ->assertJsonPath('data.doc.customer.code', $customer->code);
        foreach (['Uttara', '01711111111'] as $secret) {
            $this->assertStringNotContainsString($secret, $bill->getContent());
        }
        $this->getJson('/api/v1/public/bills/'.BillLink::token($payment))->assertOk()->assertJsonPath('data.doc.amount', 400);
        // আইডি বা ধরন বদলালে সই মেলে না
        [$head, $sign] = explode('-', $token, 2);
        foreach (["p{$invoice->id}-{$sign}", 'i'.base_convert((string) ($invoice->id + 1), 10, 36)."-{$sign}", "{$head}-".str_repeat('A', 16), $head] as $bad) {
            $this->getJson("/api/v1/public/bills/{$bad}")->assertNotFound();
        }
    }

    public function test_list_export_is_safe_and_logged(): void
    {
        $res = $this->postJson(self::API.'/list-export', ['title' => 'কাস্টমার', 'header' => ['নাম', 'বাকি'], 'rows' => [['=1+1', 500, 'বাড়তি'], ['Karim', null]]])->assertOk();
        $reader = new Reader;
        $reader->open($res->baseResponse->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        $this->assertContains(['=1+1', 500], $rows);
        $zip = new \ZipArchive;
        $zip->open($res->baseResponse->getFile()->getPathname());
        $this->assertStringNotContainsString('<f>', $zip->getFromName('xl/worksheets/sheet1.xml')); // ফর্মুলা নয়
        $zip->close();
        $this->assertSame('list_exported', AuditLog::latest('id')->first()->action);
        $this->postJson(self::API.'/list-export', ['header' => ['a'], 'rows' => array_fill(0, 5001, [1])])->assertUnprocessable();
        $this->postJson('/api/v1/reseller/list-export', ['header' => ['a'], 'rows' => [[1]]])->assertForbidden();
    }

    public function test_sms_to_picked_customers(): void
    {
        $a = $this->customer();
        $this->customer('Rahim', '01711111112');
        $this->getJson(self::API."/customers?filter[ids][]={$a->id}")->assertOk()->assertJsonCount(1, 'data');
        $this->postJson(self::API.'/sms/send', ['mode' => 'customers', 'filter' => ['ids' => [$a->id]], 'body' => 'নোটিশ'])->assertOk()->assertJsonPath('data.count', 1);
        $this->assertSame(['picked' => 1], SmsBatch::sole()->filters);
        $this->postJson(self::API.'/sms/preview', ['mode' => 'customers', 'filter' => ['ids' => range(1, 501)], 'body' => 'x'])->assertUnprocessable();
    }

    public function test_employee_photo(): void
    {
        $employee = Employee::create(['name' => 'E', 'code' => 'EMP-1', 'join_date' => '2026-01-01', 'status' => 'active']);
        $url = self::API."/hrm/employees/{$employee->id}/photo";
        $this->get($url)->assertNotFound();
        $this->post($url, ['photo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();
        $first = $this->post($url, ['photo' => UploadedFile::fake()->image('a.jpg', 300, 400)])->assertOk()->json('data.photo');
        $second = $this->post($url, ['photo' => UploadedFile::fake()->image('b.png', 300, 400)])->assertOk()->json('data.photo');
        Storage::disk('local')->assertMissing("hrm/photos/{$first}");
        Storage::disk('local')->assertExists("hrm/photos/{$second}");
        $this->get($url)->assertOk();
        $this->getJson(self::API.'/hrm/employees')->assertJsonPath('data.0.photo', $second);

        $this->as('support');
        $this->postJson($url)->assertForbidden();
        $this->as('super_admin');
        $this->deleteJson(self::API."/hrm/employees/{$employee->id}")->assertOk();
        Storage::disk('local')->assertExists("hrm/photos/{$second}");
        $this->deleteJson(self::API.'/trash/'.TrashItem::sole()->id)->assertOk();
        Storage::disk('local')->assertMissing("hrm/photos/{$second}");
    }
}
