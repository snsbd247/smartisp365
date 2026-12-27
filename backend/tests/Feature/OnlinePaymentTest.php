<?php

namespace Tests\Feature;

use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Customer\Models\Customer;
use App\Modules\Notification\Models\Alert;
use App\Modules\Package\Models\Package;
use App\Modules\Payment\Http\Controllers\PayController;
use App\Modules\Payment\Models\GatewayTransaction;
use App\Modules\Payment\Models\MfsDevice;
use App\Modules\Payment\Models\MfsMessage;
use App\Modules\Payment\Services\Gateways\BkashGateway;
use App\Modules\Payment\Services\Gateways\NagadGateway;
use App\Modules\Payment\Services\Gateways\SslCommerzGateway;
use App\Modules\Payment\Services\GatewaySettings;
use App\Modules\Payment\Services\MfsInbox;
use App\Modules\Payment\Services\OnlinePaymentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** ধাপ ৫: অনলাইন পেমেন্ট (টেস্ট গেটওয়ে, bKash, SSLCommerz, Nagad), যাচাই/মেয়াদ, পার্সোনাল bKash/Nagad ইনবক্স */
class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/studio';

    /** ব্রাউজারে অ্যাপের ঠিকানা (Apache এর /smartisp) */
    private const BASE = 'http://localhost/smartisp';

    private const BKASH = ['bkash_enabled' => true, 'bkash_sandbox' => true, 'bkash_username' => 'sandboxTokenizedUser02', 'bkash_app_key' => 'APPKEY123',
        'bkash_password' => 'BkashPass@123', 'bkash_app_secret' => 'APPSECRET456'];

    private const SSL = ['sslcommerz_enabled' => true, 'sslcommerz_sandbox' => true, 'sslcommerz_store_id' => 'smart123', 'sslcommerz_store_password' => 'smart123@ssl'];

    private Branch $branch;

    private Area $area;

    private Package $package;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        Setting::put('company', 'name', 'Smart Net');
        config(['sanctum.stateful' => ['localhost:5173', 'isp.example.com']]);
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
        $this->app['auth']->forgetGuards();
        $this->actingAs($user, 'web');

        return $user;
    }

    private function asAdmin(): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin, 'web');
    }

    /** আসল অনুরোধে কাস্টমারের সাথে অফিসের লগিন থাকে না */
    private function asCustomer(Customer $customer): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($customer, 'customer');
    }

    private function asGuest(): void
    {
        $this->app['auth']->forgetGuards();
    }

    /** ৳১০০০ এর প্যাকেজ, প্রথম মাসের পুরো বিল → বকেয়া ৳১০০০ */
    private function customer(string $name, string $mobile, ?Area $area = null): Customer
    {
        $area ??= $this->area;
        $this->asAdmin();
        $id = $this->postJson(self::API.'/customers', ['name' => $name, 'mobile' => $mobile, 'address' => 'ঢাকা', 'branch_id' => $area->zone->branch_id,
            'zone_id' => $area->zone_id, 'area_id' => $area->id])->assertCreated()->json('data.id');
        $this->postJson(self::API."/customers/{$id}/services", ['package_id' => $this->package->id, 'username' => 'u'.$mobile,
            'password' => 'pppsecret', 'start_date' => today()->toDateString(), 'first_bill' => 'full'])->assertCreated();

        return Customer::findOrFail($id);
    }

    private function settings(array $changes): TestResponse
    {
        $this->asAdmin();

        return $this->putJson(self::API.'/payment-settings', $changes + [
            'min_amount' => 10, 'max_amount' => 50000, 'inbox_auto_approve' => false,
            'bkash_enabled' => false, 'bkash_sandbox' => true,
            'nagad_enabled' => false, 'nagad_sandbox' => true,
            'sslcommerz_enabled' => false, 'sslcommerz_sandbox' => true,
        ]);
    }

    /** @return array{0: string, 1: string} [ref, গেটওয়ের পেজ] */
    private function portalPay(Customer $customer, float $amount, string $gateway): array
    {
        $this->asCustomer($customer);
        $res = $this->postJson('/api/v1/customer/pay', ['amount' => $amount, 'gateway' => $gateway, 'base' => self::BASE])->assertOk();

        return [$res->json('data.ref'), $res->json('data.url')];
    }

    private static function trx(string $ref): GatewayTransaction
    {
        return GatewayTransaction::withoutGlobalScopes()->where('ref', $ref)->sole();
    }

    /** bKash sandbox এর মতো উত্তর; $bk দিয়ে কোন পেমেন্টের কী অবস্থা তা বদলানো যায় */
    private function fakeBkash(array &$bk): void
    {
        Http::fake(function (HttpRequest $request) use (&$bk) {
            if (! str_starts_with($request->url(), BkashGateway::SANDBOX.'/')) {
                return null;
            }
            $path = substr($request->url(), strlen(BkashGateway::SANDBOX) + 1);
            $bk['calls'][] = $path;
            if ($path === 'token/grant') {
                $bk['grant'] = ['username' => $request->header('username')[0] ?? null, 'password' => $request->header('password')[0] ?? null, 'body' => $request->data()];

                return ! empty($bk['grant_fail'])
                    ? Http::response(['statusCode' => '2001', 'statusMessage' => 'Invalid App Key'], 400)
                    : Http::response(['statusCode' => '0000', 'id_token' => 'TOKEN1', 'expires_in' => 3600]);
            }
            $bk['auth'][] = ($request->header('Authorization')[0] ?? '').'|'.($request->header('X-APP-Key')[0] ?? '');
            if ($path === 'create') {
                $bk['created'][] = $request->data();
                $id = 'PAY'.count($bk['created']);
                $bk['payments'][$id] = ['amount' => $request['amount'], 'invoice' => $request['merchantInvoiceNumber']];

                return Http::response(['statusCode' => '0000', 'paymentID' => $id, 'bkashURL' => "https://sandbox.payment.bkash.com/?paymentId={$id}",
                    'transactionStatus' => 'Initiated']);
            }
            $id = (string) $request['paymentID'];
            if ($path === 'execute' && isset($bk['execute_error'][$id])) {
                return Http::response(['statusCode' => '2062', 'statusMessage' => $bk['execute_error'][$id]]);
            }
            $state = $bk['state'][$id] ?? 'Completed';

            return Http::response(array_filter([
                'statusCode' => '0000', 'paymentID' => $id, 'transactionStatus' => $state,
                'trxID' => $state === 'Completed' ? ($bk['trx'][$id] ?? 'BK'.$id) : null,
                'amount' => $bk['paid'][$id] ?? $bk['payments'][$id]['amount'] ?? null, 'currency' => 'BDT', 'intent' => 'sale',
                'merchantInvoiceNumber' => $bk['payments'][$id]['invoice'] ?? null, 'customerMsisdn' => '01770618575',
            ]));
        });
    }

    /** SSLCommerz sandbox: session, Validation API (val_id) ও tran_id দিয়ে খোঁজা */
    private function fakeSsl(array &$ssl): void
    {
        Http::fake(function (HttpRequest $request) use (&$ssl) {
            if (! str_starts_with($request->url(), SslCommerzGateway::SANDBOX.'/')) {
                return null;
            }
            $path = parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            if ($path === '/gwprocess/v4/api.php') {
                $ssl['sessions'][] = $request->data();
                $n = count($ssl['sessions']);

                return Http::response(['status' => 'SUCCESS', 'sessionkey' => "SK{$n}", 'GatewayPageURL' => "https://sandbox.sslcommerz.com/EasyCheckOut/testcde{$n}"]);
            }
            if ($path === '/validator/api/validationserverAPI.php') {
                $ssl['validated'][] = [$query['val_id'] ?? null, $query['store_id'] ?? null, $query['store_passwd'] ?? null];

                return Http::response($ssl['val'][$query['val_id'] ?? ''] ?? ['status' => 'INVALID_TRANSACTION']);
            }
            if ($path === '/validator/api/merchantTransIDvalidationAPI.php') {
                $found = $ssl['trans'][$query['tran_id'] ?? ''] ?? [];

                return Http::response(['APIConnect' => 'DONE', 'no_of_trans_found' => count($found), 'element' => $found]);
            }

            return null;
        });
    }

    private static function sslValid(string $ref, float $amount, string $bankTranId, string $risk = '0'): array
    {
        $money = number_format($amount, 2, '.', '');

        return ['status' => 'VALID', 'tran_id' => $ref, 'val_id' => 'V'.$bankTranId, 'amount' => $money, 'currency_type' => 'BDT', 'currency_amount' => $money,
            'bank_tran_id' => $bankTranId, 'card_type' => 'BKASH-BKash', 'card_no' => '01711XXXXXX', 'risk_level' => $risk];
    }

    /** @return array{private: string, public: string} টেস্টের জন্য নতুন RSA key (কোথাও রাখা হয় না) */
    private static function rsa(): array
    {
        $config = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf'; // Windows এর PHP নিজে openssl.cnf খুঁজে পায় না
        $extra = is_file($config) ? ['config' => $config] : [];
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + $extra);
        openssl_pkey_export($key, $private, null, $extra);

        return ['private' => $private, 'public' => openssl_pkey_get_details($key)['key']];
    }

    /** Nagad sandbox: পাঠানো তথ্য Nagad এর private key দিয়ে খোলে, সই মার্চেন্টের public key দিয়ে যাচাই করে, উত্তর মার্চেন্টের key দিয়ে বন্ধ করে */
    private function fakeNagad(array &$ng, array $nagad, array $merchant): void
    {
        Http::fake(function (HttpRequest $request) use (&$ng, $nagad, $merchant) {
            if (! str_starts_with($request->url(), NagadGateway::SANDBOX.'/')) {
                return null;
            }
            $path = substr($request->url(), strlen(NagadGateway::SANDBOX));
            $ng['headers'] = [$request->header('X-KM-Api-Version')[0] ?? null, $request->header('X-KM-IP-V4')[0] ?? null, $request->header('X-KM-Client-Type')[0] ?? null];
            $open = function () use ($request, $nagad, $merchant): array {
                $plain = '';
                openssl_private_decrypt((string) base64_decode((string) $request['sensitiveData']), $plain, $nagad['private'], OPENSSL_PKCS1_PADDING);

                return ['data' => json_decode((string) $plain, true),
                    'signed' => openssl_verify((string) $plain, (string) base64_decode((string) $request['signature']), $merchant['public'], OPENSSL_ALGO_SHA256) === 1];
            };
            if (preg_match('#^/check-out/initialize/([^/]+)/([^/]+)$#', $path, $m)) {
                $id = 'NREF'.(count($ng['orders'] ?? []) + 1);
                $ng['orders'][$id] = $m[2];
                $ng['init'] = $open() + ['merchant' => $m[1], 'order' => $m[2], 'account' => $request['accountNumber']];
                openssl_public_encrypt(json_encode(['paymentReferenceId' => $id, 'challenge' => "CH-{$id}", 'acceptDateTime' => '20261210100000']),
                    $sealed, $merchant['public'], OPENSSL_PKCS1_PADDING);

                return Http::response(['sensitiveData' => base64_encode($sealed), 'signature' => 'nagad-signature']);
            }
            if (preg_match('#^/check-out/complete/(NREF\d+)$#', $path, $m)) {
                $ng['complete'] = $open() + ['callback' => $request['merchantCallbackURL']];
                $ng['amount'][$m[1]] = $ng['complete']['data']['amount'] ?? null;

                return Http::response(['status' => 'Success', 'callBackUrl' => "https://sandbox-ssl.mynagad.com/check-out/{$m[1]}"]);
            }
            if (preg_match('#^/verify/payment/(NREF\d+)$#', $path, $m)) {
                return Http::response(['merchantId' => '683002007104225', 'orderId' => $ng['orders'][$m[1]] ?? null, 'paymentRefId' => $m[1],
                    'amount' => $ng['amount'][$m[1]] ?? null, 'clientMobileNo' => '017****1111', 'issuerPaymentRefNo' => "NG{$m[1]}",
                    'status' => $ng['status'][$m[1]] ?? 'Success', 'statusCode' => '000']);
            }

            return null;
        });
    }

    // ── টেস্ট গেটওয়ে: পোর্টাল ও Quick Pay ─────────────────

    public function test_portal_pay_with_test_gateway(): void
    {
        config(['services.payment.test_gateway' => true]);
        $karim = $this->customer('করিম উদ্দিন', '01711111111');

        $this->asGuest();
        $this->getJson('/api/v1/public/pay/options')->assertOk()
            ->assertJsonPath('data.gateways', [['name' => 'test', 'label' => 'টেস্ট পেমেন্ট', 'sandbox' => true]])
            ->assertJsonPath('data.min', 10)->assertJsonPath('data.max', 50000); // JSON এ 10.0 → 10

        // সীমার বাইরে বা বন্ধ গেটওয়ে
        $this->asCustomer($karim);
        $this->postJson('/api/v1/customer/pay', ['amount' => 5, 'gateway' => 'test'])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->postJson('/api/v1/customer/pay', ['amount' => 600, 'gateway' => 'bkash'])->assertUnprocessable()->assertJsonValidationErrors('gateway');
        $this->assertSame(0, GatewayTransaction::count());

        [$ref, $url] = $this->portalPay($karim, 600, 'test');
        $this->assertMatchesRegularExpression('/^OP261210[A-Z0-9]{12}$/', $ref);
        $this->assertSame(self::BASE."/api/v1/pay/test/{$ref}", $url);
        $trx = self::trx($ref);
        $this->assertSame(['initiated', 'portal', true, $karim->id, 600.0, "TEST-{$ref}"], [$trx->status, $trx->source, $trx->sandbox, $trx->customer_id, $trx->amount, $trx->gateway_payment_id]);
        $this->assertSame(self::BASE."/account/pay/result?ref={$ref}", $trx->meta['return']);

        // টেস্ট গেটওয়ের পেজ: নাম ঢাকা, তিনটে বোতাম
        $this->asGuest();
        $page = $this->get("/api/v1/pay/test/{$ref}")->assertOk()->assertSee('৳ 600.00', false)->assertSee('ক***ম উ***ন', false)->getContent();
        $this->assertStringContainsString(self::BASE."/api/v1/pay/callback/test/{$ref}?status=success", $page);
        $this->assertStringNotContainsString('করিম', $page);

        // সফল → ফলাফলের পেজে ফেরা, টাকা জমা
        $this->get("/api/v1/pay/callback/test/{$ref}?status=success")->assertRedirect(self::BASE."/account/pay/result?ref={$ref}");
        $trx->refresh();
        $payment = Payment::sole();
        $this->assertSame(['success', $payment->id, 'test', 600.0, $trx->gateway_trx_id, $trx->id, null],
            [$trx->status, $trx->payment_id, $payment->method, (float) $payment->amount, $payment->reference, $payment->gateway_transaction_id, $payment->collected_by]);
        $this->assertStringContainsString('স্যান্ডবক্স', $payment->note);
        $this->assertStringContainsString($ref, $payment->note);
        $this->assertSame(400.0, (float) $karim->fresh()->balance);

        // রিফ্রেশ বা দুবার callback → আর জমা নয়; পেজও আর নেই
        $this->get("/api/v1/pay/callback/test/{$ref}?status=success")->assertRedirect(self::BASE."/account/pay/result?ref={$ref}");
        $this->assertSame(1, Payment::count());
        $this->get("/api/v1/pay/test/{$ref}")->assertNotFound();

        $this->getJson("/api/v1/public/pay/status/{$ref}")->assertOk()
            ->assertJsonPath('data.status', 'success')->assertJsonPath('data.receipt_no', $payment->receipt_no)->assertJsonPath('data.due', 400)
            ->assertJsonPath('data.customer', ['code' => $karim->code, 'name' => 'ক***ম উ***ন'])->assertJsonPath('data.sandbox', true)
            ->assertJsonPath('data.gateway_label', 'টেস্ট পেমেন্ট')->assertJsonPath('data.error', null);
        $this->getJson('/api/v1/public/pay/status/OPNOTFOUND1')->assertNotFound();

        // নিজের পোর্টালে লগিন থাকলে স্লিপে পুরো নাম, অন্য কাস্টমার দেখলে ঢাকা
        $this->asCustomer($karim);
        $this->getJson("/api/v1/public/pay/status/{$ref}")->assertJsonPath('data.customer.name', 'করিম উদ্দিন');
        $this->asCustomer($this->customer('রহিম', '01711111112'));
        $this->getJson("/api/v1/public/pay/status/{$ref}")->assertJsonPath('data.customer.name', 'ক***ম উ***ন');

        // Studio: অনলাইন ট্রানজেকশন, সারাংশ, পেমেন্টে online চিহ্ন
        $this->asAdmin();
        $this->getJson(self::API.'/online-payments')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.status', 'success')
            ->assertJsonPath('data.0.payment.receipt_no', $payment->receipt_no)->assertJsonPath('data.0.customer.code', $karim->code);
        $this->getJson(self::API.'/online-payments?filter[status]=failed')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::API.'/online-payments?filter[search]='.$karim->code)->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson(self::API.'/online-payments/summary')->assertOk()->assertJsonPath('data.today', ['count' => 1, 'amount' => 600])
            ->assertJsonPath('data.month.count', 1)->assertJsonPath('data.pending', 0);
        $this->getJson(self::API."/billing/payments/{$payment->id}")->assertOk()->assertJsonPath('data.online', true)->assertJsonPath('data.method', 'test');
        $this->postJson(self::API."/online-payments/{$trx->id}/verify")->assertStatus(409);

        // টেস্ট গেটওয়ে বন্ধ হলে আর শুরু করা যায় না
        config(['services.payment.test_gateway' => false]);
        $this->asCustomer($karim);
        $this->postJson('/api/v1/customer/pay', ['amount' => 100, 'gateway' => 'test'])->assertUnprocessable()->assertJsonValidationErrors('gateway');
    }

    public function test_quick_pay_lookup_failure_and_cancel(): void
    {
        config(['services.payment.test_gateway' => true]);
        $karim = $this->customer('Karim', '01711111111');
        $karim->forceFill(['code' => '000123'])->saveQuietly();

        $this->asGuest();
        $this->getJson('/api/v1/public/quick-pay')->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->getJson('/api/v1/public/quick-pay?code=999999')->assertNotFound();
        $this->getJson('/api/v1/public/quick-pay?code=123')->assertOk() // শূন্য ছাড়া লিখলেও চলে
            ->assertJsonPath('data', ['code' => '000123', 'name' => 'K***m', 'due' => 1000]);
        $this->postJson('/api/v1/public/quick-pay', ['code' => '000123', 'amount' => 60000, 'gateway' => 'test'])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->postJson('/api/v1/public/quick-pay', ['code' => '999999', 'amount' => 500, 'gateway' => 'test'])->assertNotFound();

        // ব্যর্থ
        $ref = $this->postJson('/api/v1/public/quick-pay', ['code' => '000123', 'amount' => 1000, 'gateway' => 'test', 'base' => self::BASE])->assertOk()->json('data.ref');
        $this->assertSame(['quick_pay', self::BASE."/pay/result?ref={$ref}"], [self::trx($ref)->source, self::trx($ref)->meta['return']]);
        $this->get("/api/v1/pay/callback/bkash/{$ref}?status=success")->assertNotFound(); // অন্য গেটওয়ের পথে নয়
        $this->get("/api/v1/pay/callback/test/{$ref}?status=failure")->assertRedirect(self::BASE."/pay/result?ref={$ref}");
        $this->getJson("/api/v1/public/pay/status/{$ref}")->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.source', 'quick_pay')
            ->assertJsonPath('data.error', 'টেস্ট: ব্যর্থ বেছে নেওয়া হয়েছে')->assertJsonPath('data.due', null)->assertJsonPath('data.receipt_no', null);

        // বাতিল; অন্য সাইটের base নেওয়া হয় না
        $res = $this->postJson('/api/v1/public/quick-pay', ['code' => '000123', 'amount' => 500, 'gateway' => 'test', 'base' => 'https://evil.example/x'])->assertOk();
        $ref2 = $res->json('data.ref');
        $this->assertSame("http://localhost/api/v1/pay/test/{$ref2}", $res->json('data.url'));
        $this->get("/api/v1/pay/callback/test/{$ref2}?status=cancel")->assertRedirect("http://localhost/pay/result?ref={$ref2}");
        $this->assertSame(['failed', 'cancelled'], GatewayTransaction::orderBy('id')->pluck('status')->all());
        $this->assertSame(0, Payment::count());
        $this->assertSame(1000.0, (float) $karim->fresh()->balance);
    }

    public function test_safe_base_and_name_mask(): void
    {
        $request = Request::create('http://localhost/api/v1/customer/pay', 'POST');
        $cases = [
            'http://localhost/smartisp/' => 'http://localhost/smartisp',
            'http://localhost:5173' => 'http://localhost:5173',
            'https://isp.example.com/smartisp' => 'https://isp.example.com/smartisp',
            'https://evil.example/smartisp' => 'http://localhost',
            'javascript:alert(1)' => 'http://localhost',
            'http://localhost/smartisp?x=1' => 'http://localhost',
            'http://user@localhost/smartisp' => 'http://localhost',
            '//evil.example' => 'http://localhost',
            '' => 'http://localhost',
        ];
        foreach ($cases as $base => $expected) {
            $this->assertSame($expected, OnlinePaymentService::safeBase($base, $request), $base);
        }
        $this->assertSame('ক***ম উ***ন', PayController::mask('করিম  উদ্দিন'));
        $this->assertSame('A* R***m', PayController::mask('Al Rahim'));
    }

    // ── আসল গেটওয়ে (Http::fake — বাইরে কিছু যায় না) ─────────

    public function test_bkash_checkout_execute_and_safety_checks(): void
    {
        $karim = $this->customer('Karim', '01711111111');
        $bk = [];
        $this->fakeBkash($bk);
        $this->settings(self::BKASH)->assertOk();

        // ১. সফল: create → PIN → callback → execute
        [$ref, $url] = $this->portalPay($karim, 500, 'bkash');
        $this->assertSame('https://sandbox.payment.bkash.com/?paymentId=PAY1', $url);
        $this->assertSame(['mode' => '0011', 'payerReference' => $karim->code, 'callbackURL' => self::BASE."/api/v1/pay/callback/bkash/{$ref}",
            'amount' => '500.00', 'currency' => 'BDT', 'intent' => 'sale', 'merchantInvoiceNumber' => $ref], $bk['created'][0]);
        $this->assertSame(['sandboxTokenizedUser02', 'BkashPass@123', ['app_key' => 'APPKEY123', 'app_secret' => 'APPSECRET456']],
            [$bk['grant']['username'], $bk['grant']['password'], $bk['grant']['body']]);
        $this->assertSame('PAY1', self::trx($ref)->gateway_payment_id);
        $this->asGuest();
        $this->get("/api/v1/pay/callback/bkash/{$ref}?paymentID=PAY1&status=success&signature=x")->assertRedirect(self::BASE."/account/pay/result?ref={$ref}");
        $trx = self::trx($ref);
        $this->assertSame(['success', 'BKPAY1', '01770618575'], [$trx->status, $trx->gateway_trx_id, $trx->payer]);
        $this->assertSame(['bkash', 'BKPAY1', 500.0], [Payment::sole()->method, Payment::sole()->reference, (float) Payment::sole()->amount]);

        // ২. বাতিল
        [$ref2] = $this->portalPay($karim, 300, 'bkash');
        $this->asGuest();
        $this->get("/api/v1/pay/callback/bkash/{$ref2}?paymentID=PAY2&status=cancel")->assertRedirect();
        $this->assertSame('cancelled', self::trx($ref2)->status);

        // ৩. অন্য পেমেন্টের paymentID নিয়ে ফেরা
        [$ref3] = $this->portalPay($karim, 200, 'bkash');
        $this->asGuest();
        $this->get("/api/v1/pay/callback/bkash/{$ref3}?paymentID=PAY1&status=success")->assertRedirect();
        $this->assertSame(['failed', 'bKash: paymentID মেলেনি'], [self::trx($ref3)->status, self::trx($ref3)->error]);

        // ৪. টাকার অঙ্ক মেলেনি → জমা নয়, অফিসে সতর্কবার্তা
        [$ref4] = $this->portalPay($karim, 250, 'bkash');
        $bk['paid']['PAY4'] = '200.00';
        $this->asGuest();
        $this->get("/api/v1/pay/callback/bkash/{$ref4}?paymentID=PAY4&status=success")->assertRedirect();
        $this->assertSame('failed', self::trx($ref4)->status);
        $this->assertStringContainsString('টাকার অঙ্ক মেলেনি', self::trx($ref4)->error);
        $this->assertSame(Alert::WARNING, Alert::where('key', "payment:review:{$ref4}")->sole()->severity);

        // ৫. একই TrxID আবার → জমা নয়
        [$ref5] = $this->portalPay($karim, 100, 'bkash');
        $bk['trx']['PAY5'] = 'BKPAY1';
        $this->asGuest();
        $this->get("/api/v1/pay/callback/bkash/{$ref5}?paymentID=PAY5&status=success")->assertRedirect();
        $this->assertStringContainsString('আগেই জমা হয়েছে', self::trx($ref5)->error);
        $this->assertTrue(Alert::where('key', "payment:review:{$ref5}")->exists());

        // ৬. execute এ উত্তর গোলমাল, কিন্তু status এ Completed → জমা
        [$ref6] = $this->portalPay($karim, 150, 'bkash');
        $bk['execute_error']['PAY6'] = 'Payment already completed';
        $this->asGuest();
        $this->get("/api/v1/pay/callback/bkash/{$ref6}?paymentID=PAY6&status=success")->assertRedirect();
        $this->assertSame(['success', 'BKPAY6'], [self::trx($ref6)->status, self::trx($ref6)->gateway_trx_id]);

        $this->assertSame(2, Payment::count());
        $this->assertSame(350.0, (float) $karim->fresh()->balance);
        $this->assertSame(1, count(array_keys($bk['calls'], 'token/grant', true))); // টোকেন একবার নিয়ে রেখে দেওয়া
        $this->assertSame(['TOKEN1|APPKEY123'], array_values(array_unique($bk['auth'])));
    }

    public function test_sslcommerz_validation_ipn_and_risk(): void
    {
        $karim = $this->customer('Karim', '01711111111');
        $ssl = [];
        $this->fakeSsl($ssl);
        $this->settings(self::SSL)->assertOk();

        [$ref, $url] = $this->portalPay($karim, 700, 'sslcommerz');
        $this->assertSame('https://sandbox.sslcommerz.com/EasyCheckOut/testcde1', $url);
        $session = $ssl['sessions'][0];
        $this->assertSame(['smart123', 'smart123@ssl', '700.00', 'BDT', $ref, $karim->code],
            [$session['store_id'], $session['store_passwd'], $session['total_amount'], $session['currency'], $session['tran_id'], $session['value_a']]);
        $this->assertSame([self::BASE."/api/v1/pay/callback/sslcommerz/{$ref}", self::BASE.'/api/v1/pay/ipn/sslcommerz'], [$session['success_url'], $session['ipn_url']]);
        $this->assertSame('SK1', self::trx($ref)->gateway_payment_id);

        // ফেরত আসা ফর্মের কথা বিশ্বাস নয়: val_id যাচাই না হলে সফল নয়
        $this->asGuest();
        $this->post("/api/v1/pay/callback/sslcommerz/{$ref}", ['tran_id' => $ref, 'val_id' => 'FORGED', 'status' => 'VALID', 'amount' => '700.00'])->assertRedirect();
        $this->assertSame(['failed', 0], [self::trx($ref)->status, Payment::count()]);

        // সফল (POST ফেরত) — পরে IPN এলেও দুবার নয়
        [$ref2] = $this->portalPay($karim, 700, 'sslcommerz');
        $ssl['val']['V2'] = self::sslValid($ref2, 700, 'SSLBANK2');
        $this->asGuest();
        $this->post("/api/v1/pay/callback/sslcommerz/{$ref2}", ['tran_id' => $ref2, 'val_id' => 'V2', 'status' => 'VALID', 'amount' => '700.00'])
            ->assertRedirect(self::BASE."/account/pay/result?ref={$ref2}");
        $this->assertSame(['V2', 'smart123', 'smart123@ssl'], end($ssl['validated']));
        $payment = Payment::sole();
        $this->assertSame(['sslcommerz', 'SSLBANK2', 700.0], [$payment->method, $payment->reference, (float) $payment->amount]);
        $this->post('/api/v1/pay/ipn/sslcommerz', ['tran_id' => $ref2, 'val_id' => 'V2', 'status' => 'VALID'])->assertOk()->assertSee('OK');
        $this->assertSame(1, Payment::count());

        // কাস্টমার ফিরে না এলেও IPN এ জমা
        [$ref3] = $this->portalPay($karim, 100, 'sslcommerz');
        $ssl['val']['V3'] = self::sslValid($ref3, 100, 'SSLBANK3');
        $this->asGuest();
        $this->post('/api/v1/pay/ipn/sslcommerz', ['tran_id' => $ref3, 'val_id' => 'V3', 'status' => 'VALID'])->assertOk();
        $this->assertSame('success', self::trx($ref3)->status);
        $this->post('/api/v1/pay/ipn/sslcommerz', ['tran_id' => 'OPUNKNOWN1', 'val_id' => 'V3'])->assertOk(); // অজানা — কিছু হয় না

        // অন্য লেনদেনের val_id → tran_id মেলে না
        [$ref4] = $this->portalPay($karim, 100, 'sslcommerz');
        $this->asGuest();
        $this->post("/api/v1/pay/callback/sslcommerz/{$ref4}", ['tran_id' => $ref4, 'val_id' => 'V3', 'status' => 'VALID'])->assertRedirect();
        $this->assertSame(['failed', 'SSLCommerz: tran_id মেলেনি'], [self::trx($ref4)->status, self::trx($ref4)->error]);

        // ঝুঁকিপূর্ণ লেনদেন → হাতে যাচাই
        [$ref5] = $this->portalPay($karim, 100, 'sslcommerz');
        $ssl['val']['V5'] = self::sslValid($ref5, 100, 'SSLBANK5', risk: '1');
        $this->asGuest();
        $this->post("/api/v1/pay/callback/sslcommerz/{$ref5}", ['tran_id' => $ref5, 'val_id' => 'V5', 'status' => 'VALID'])->assertRedirect();
        $this->assertStringContainsString('হাতে যাচাই', self::trx($ref5)->error);

        // বাতিল (val_id ছাড়া)
        [$ref6] = $this->portalPay($karim, 100, 'sslcommerz');
        $this->asGuest();
        $this->post("/api/v1/pay/callback/sslcommerz/{$ref6}", ['tran_id' => $ref6, 'status' => 'CANCELLED'])->assertRedirect();
        $this->assertSame('cancelled', self::trx($ref6)->status);

        // ফর্ম ছাড়া ফিরলে tran_id দিয়ে নিজে খোঁজা
        [$ref7] = $this->portalPay($karim, 100, 'sslcommerz');
        $ssl['trans'][$ref7] = [['status' => 'FAILED', 'tran_id' => $ref7], ['status' => 'VALIDATED'] + self::sslValid($ref7, 100, 'SSLBANK7')];
        $this->asGuest();
        $this->get("/api/v1/pay/callback/sslcommerz/{$ref7}")->assertRedirect();
        $this->assertSame(['success', 'SSLBANK7'], [self::trx($ref7)->status, self::trx($ref7)->gateway_trx_id]);

        $this->assertSame(3, Payment::count());
        $this->assertSame(100.0, (float) $karim->fresh()->balance);
    }

    public function test_nagad_encrypted_checkout(): void
    {
        $karim = $this->customer('Karim', '01711111111');
        [$nagad, $merchant] = [self::rsa(), self::rsa()];
        $ng = [];
        $this->fakeNagad($ng, $nagad, $merchant);
        $raw = preg_replace('/-----[^-]+-----|\s+/', '', $nagad['public']); // Nagad শুধু base64 লেখা দেয়

        $this->settings(['nagad_public_key' => 'not-a-key'])->assertUnprocessable()->assertJsonValidationErrors('nagad_public_key');
        $this->settings(['nagad_private_key' => 'not-a-key'])->assertUnprocessable()->assertJsonValidationErrors('nagad_private_key');
        $this->settings(['nagad_enabled' => true, 'nagad_merchant_id' => '683002007104225', 'nagad_merchant_number' => '01700000000',
            'nagad_public_key' => $raw, 'nagad_private_key' => $merchant['private']])->assertOk();

        [$ref, $url] = $this->portalPay($karim, 800, 'nagad');
        $this->assertSame('https://sandbox-ssl.mynagad.com/check-out/NREF1', $url);
        $this->assertTrue($ng['init']['signed'], 'মার্চেন্টের key দিয়ে সই');
        $this->assertSame(['683002007104225', $ref, '683002007104225', $ref, '01700000000'],
            [$ng['init']['merchant'], $ng['init']['order'], $ng['init']['data']['merchantId'], $ng['init']['data']['orderId'], $ng['init']['account']]);
        $this->assertTrue($ng['complete']['signed']);
        $this->assertSame(['800.00', 'CH-NREF1', '050', self::BASE."/api/v1/pay/callback/nagad/{$ref}"],
            [$ng['complete']['data']['amount'], $ng['complete']['data']['challenge'], $ng['complete']['data']['currencyCode'], $ng['complete']['callback']]);
        $this->assertSame(['v-0.2.0', '127.0.0.1', 'PC_WEB'], $ng['headers']);
        $this->assertSame('NREF1', self::trx($ref)->gateway_payment_id);

        // ফেরার ঠিকানা বিশ্বাস না করে Nagad কে জিজ্ঞেস
        $this->asGuest();
        $this->get("/api/v1/pay/callback/nagad/{$ref}?merchant=683002007104225&order_id={$ref}&payment_ref_id=NREF1&status=Success&status_code=00_0000_000")
            ->assertRedirect(self::BASE."/account/pay/result?ref={$ref}");
        $payment = Payment::sole();
        $this->assertSame(['nagad', 'NGNREF1', 800.0], [$payment->method, $payment->reference, (float) $payment->amount]);

        // বাতিল
        [$ref2] = $this->portalPay($karim, 100, 'nagad');
        $this->asGuest();
        $this->get("/api/v1/pay/callback/nagad/{$ref2}?order_id={$ref2}&payment_ref_id=NREF2&status=Aborted")->assertRedirect();
        $this->assertSame('cancelled', self::trx($ref2)->status);

        // অন্য লেনদেনের payment_ref_id
        [$ref3] = $this->portalPay($karim, 100, 'nagad');
        $this->asGuest();
        $this->get("/api/v1/pay/callback/nagad/{$ref3}?order_id={$ref3}&payment_ref_id=NREF1&status=Success")->assertRedirect();
        $this->assertSame('failed', self::trx($ref3)->status);

        // Nagad এ এখনো চলছে → অপেক্ষা (পরে যাচাই)
        [$ref4] = $this->portalPay($karim, 100, 'nagad');
        $ng['status']['NREF4'] = 'InProgress';
        $this->asGuest();
        $this->get("/api/v1/pay/callback/nagad/{$ref4}?order_id={$ref4}&payment_ref_id=NREF4&status=Success")->assertRedirect();
        $this->assertSame('initiated', self::trx($ref4)->status);
        $this->assertSame(1, Payment::count());
    }

    public function test_pending_payments_are_verified_then_expire(): void
    {
        $karim = $this->customer('Karim', '01711111111');
        $bk = [];
        $this->fakeBkash($bk);
        $this->settings(self::BKASH)->assertOk();
        [$ref1] = $this->portalPay($karim, 500, 'bkash'); // PIN দিয়েছেন, কিন্তু ব্রাউজার ফেরেনি
        [$ref2] = $this->portalPay($karim, 300, 'bkash'); // কখনো শেষ হয়নি
        $bk['state'] = ['PAY1' => 'Initiated', 'PAY2' => 'Initiated'];
        $checks = fn () => GatewayTransaction::withoutGlobalScopes()->orderBy('id')->get(['status', 'checks'])->map(fn ($t) => "{$t->status}:{$t->checks}")->all();

        $this->artisan('payments:verify')->assertSuccessful(); // ৩ মিনিট হয়নি — কাস্টমার হয়তো এখনো bKash এর পেজে
        $this->assertSame(['initiated:0', 'initiated:0'], $checks());
        $this->travel(5)->minutes();
        $this->artisan('payments:verify')->assertSuccessful();
        $this->assertSame(['initiated:1', 'initiated:1'], $checks());

        $bk['state']['PAY1'] = 'Completed';
        $this->travel(2)->minutes();
        $this->artisan('payments:verify')->assertSuccessful(); // ৪ মিনিটের আগে আবার নয়
        $this->assertSame(['initiated:1', 'initiated:1'], $checks());
        $this->travel(3)->minutes();
        $this->artisan('payments:verify')->expectsOutputToContain('সফল 1টা')->assertSuccessful();
        $this->assertSame(['success:2', 'initiated:2'], $checks());
        $this->assertSame(['BKPAY1', 500.0], [Payment::sole()->reference, (float) Payment::sole()->amount]);

        // Studio থেকে "এখনই যাচাই"
        $this->asAdmin();
        $this->postJson(self::API.'/online-payments/'.self::trx($ref2)->id.'/verify')->assertOk()
            ->assertJsonPath('data.status', 'initiated')->assertJsonPath('message', 'গেটওয়েতে এখনো পরিশোধ হয়নি');
        $this->getJson(self::API.'/online-payments/summary')->assertJsonPath('data.pending', 1);

        // ২৪ ঘণ্টা পার → মেয়াদ শেষ
        $this->travel(25)->hours();
        $this->artisan('payments:verify')->assertSuccessful();
        $this->assertSame(['success:2', 'expired:4'], $checks());
        $this->assertSame('সময়ের মধ্যে পরিশোধ হয়নি', self::trx($ref2)->error);
        $this->assertSame('success', self::trx($ref1)->status);
        $this->getJson(self::API.'/online-payments?filter[status]=expired')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.ref', $ref2);
    }

    // ── পার্সোনাল bKash/Nagad ইনবক্স ───────────────────────

    public static function smsSamples(): array
    {
        return [
            'bKash received' => ['bKash', 'You have received Tk 1,500.00 from 01712345678. Ref 000123. Fee Tk 0.00. Balance Tk 2,345.50. TrxID BLN3XYZ0QH at 23/12/2026 14:35',
                ['wallet' => 'bkash', 'kind' => 'received', 'amount' => 1500.0, 'from_number' => '01712345678', 'trx_id' => 'BLN3XYZ0QH', 'reference' => '000123']],
            'bKash cash in' => ['bKash', 'Cash In Tk 2,000.00 from 01712345678 successful. Fee Tk 0.00. Balance Tk 4,345.50. TrxID BLN4ABC1DE at 23/12/2026 15:00',
                ['wallet' => 'bkash', 'kind' => 'cash_in', 'amount' => 2000.0, 'from_number' => '01712345678', 'trx_id' => 'BLN4ABC1DE', 'reference' => null]],
            'Nagad received' => ['NAGAD', "Money Received.\nAmount: Tk 300.00\nSender: 01812345678\nRef: 123\nTxnID: 73KF8G2A\nBalance: Tk 1,500.00\n23/12/2026 10:05",
                ['wallet' => 'nagad', 'kind' => 'received', 'amount' => 300.0, 'from_number' => '01812345678', 'trx_id' => '73KF8G2A', 'reference' => '123']],
            'Rocket received' => ['16216', 'Tk1,200.00 received from A/C:01912345678 Fee:Tk0.00, Your A/C Balance: Tk3,000.00 TxnId:1234567890 Date:23-DEC-26 10:10:00 am.',
                ['wallet' => 'rocket', 'kind' => 'received', 'amount' => 1200.0, 'from_number' => '01912345678', 'trx_id' => '1234567890', 'reference' => null]],
            'unknown sender, bKash text' => [null, 'You have received Tk 50 from 01612345678. Ref Karim 000777. Fee Tk 0.00. Balance Tk 50.00. TrxID abc123def at 23/12/2026',
                ['wallet' => 'bkash', 'kind' => 'received', 'amount' => 50.0, 'from_number' => '01612345678', 'trx_id' => 'ABC123DEF', 'reference' => 'Karim 000777']],
            'OTP' => ['bKash', 'Your bKash verification code is 123456. It will expire in 2 minutes.', null],
            'cash out' => ['bKash', 'Cash Out Tk 500.00 to 01711111111 successful. Fee Tk 9.25. Balance Tk 990.75. TrxID 9LN7ZZZZZZ at 23/12/2026', null],
            'send money' => ['bKash', 'Send Money Tk 500.00 to 01711111111 successful. Ref 1. Fee Tk 5.00. Balance Tk 495.00. TrxID 9LN7YYYYYY at 23/12/2026', null],
        ];
    }

    #[DataProvider('smsSamples')]
    public function test_mfs_sms_parser(?string $sender, string $text, ?array $expected): void
    {
        $this->assertSame($expected, MfsInbox::parse($text, $sender));
    }

    public function test_personal_inbox_device_matching_and_approval(): void
    {
        $karim = $this->customer('Karim', '01711111111');
        $karim->forceFill(['code' => '000123'])->saveQuietly();
        $rahim = $this->customer('Rahim', '01811111111');

        // কাস্টমার মেলানো: Ref এ আইডি (শূন্য ছাড়াও, তবে ১–২ অঙ্ক নয়) বা মোবাইল, না হলে যে নম্বর থেকে এসেছে
        $this->asGuest();
        $this->assertSame([$karim->id, 'reference'], [MfsInbox::match('123', null)[0]?->id, MfsInbox::match('123', null)[1]]);
        $this->assertSame([null, null], MfsInbox::match('23', null));
        $this->assertSame([$rahim->id, 'reference'], [MfsInbox::match('bill 01811111111', '01999888777')[0]?->id, MfsInbox::match('bill 01811111111', null)[1]]);
        $this->assertSame([$rahim->id, 'mobile'], [MfsInbox::match(null, '8801811111111')[0]?->id, MfsInbox::match(null, '8801811111111')[1]]);

        // ফোন যোগ: টোকেন একবারই দেখানো হয়, শুধু হ্যাশ থাকে
        $this->asAdmin();
        $created = $this->postJson(self::API.'/mfs/devices', ['name' => 'অফিসের ফোন', 'number' => '01700000000'])->assertCreated();
        $token = $created->json('data.token');
        $this->assertSame([40, substr($token, -4)], [strlen($token), $created->json('data.device.token_hint')]);
        $device = MfsDevice::sole();
        $this->assertSame(hash('sha256', $token), $device->token_hash);
        $list = $this->getJson(self::API.'/mfs/devices')->assertOk()->assertJsonPath('data.url', 'http://localhost/api/v1/mfs/inbox');
        $this->assertStringNotContainsString($token, $list->getContent());
        $this->assertStringNotContainsString($device->token_hash, $list->getContent());
        $this->assertStringNotContainsString($device->token_hash, DB::table('audit_logs')->get()->toJson());

        // টোকেন ছাড়া বা ভুল টোকেনে নয়
        $this->asGuest();
        $bkash = "You have received Tk 500.00 from 01999888777. Ref {$karim->code}. Fee Tk 0.00. Balance Tk 1,500.00. TrxID BLN3XYZ0QH at 10/12/2026 09:55";
        $this->postJson('/api/v1/mfs/inbox', ['from' => 'bKash', 'text' => $bkash])->assertUnauthorized();
        $this->postJson('/api/v1/mfs/inbox', ['from' => 'bKash', 'text' => $bkash], ['X-Device-Token' => str_repeat('x', 40)])->assertUnauthorized();
        $send = fn (string $from, string $text) => $this->postJson('/api/v1/mfs/inbox', ['from' => $from, 'text' => $text], ['X-Device-Token' => $token])->assertOk();
        $this->postJson('/api/v1/mfs/inbox', ['from' => 'bKash'], ['X-Device-Token' => $token])->assertUnprocessable();

        // bKash: Ref এ কাস্টমার আইডি → মিলেছে; একই SMS আবার এলে আগেরটাই
        $id = $send('bKash', $bkash)->assertJsonPath('data.status', 'matched')->json('data.id');
        $send('bKash', $bkash)->assertJsonPath('data.id', $id);
        $m = MfsMessage::findOrFail($id);
        $this->assertSame(['bkash', 'received', 500.0, '01999888777', 'BLN3XYZ0QH', '000123', $karim->id, 'reference', $device->id, null],
            [$m->wallet, $m->kind, $m->amount, $m->from_number, $m->trx_id, $m->reference, $m->customer_id, $m->match_by, $m->mfs_device_id, $m->note]);
        $this->assertNotNull($device->fresh()->last_seen_at);

        // Nagad: অন্য নামের ঘর (forwarder অ্যাপ ভেদে), Bearer টোকেন, ms timestamp; Ref নেই → মোবাইলে মিল
        $nagad = "Money Received.\nAmount: Tk 300.00\nSender: 01811111111\nRef: N/A\nTxnID: 73KF8G2A\nBalance: Tk 1,800.00\n10/12/2026 09:58";
        $this->postJson('/api/v1/mfs/inbox', ['sender' => 'NAGAD', 'message' => $nagad, 'receivedStamp' => now()->subMinutes(2)->getTimestampMs()],
            ['Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('data.status', 'matched');
        $n = MfsMessage::where('wallet', 'nagad')->sole();
        $this->assertSame([300.0, null, $rahim->id, 'mobile', '2026-12-10 09:58:00'], [$n->amount, $n->reference, $n->customer_id, $n->match_by, $n->received_at->format('Y-m-d H:i:s')]);

        // Rocket: কারো সাথে মেলেনি; ভুয়া প্রেরক → সন্দেহজনক; OTP ও ক্যাশ আউট → বাদ
        $send('16216', 'Tk1,200.00 received from A/C:01912345678 Fee:Tk0.00, Your A/C Balance: Tk3,000.00 TxnId:1234567890 Date:10-DEC-26 09:59:00 am.')
            ->assertJsonPath('data.status', 'new');
        $spoofId = $send('01999888777', "You have received Tk 5,000.00 from 01999888777. Ref {$karim->code}. Fee Tk 0.00. Balance Tk 9,500.00. TrxID FAKE12345X at 10/12/2026 09:59")
            ->assertJsonPath('data.status', 'matched')->json('data.id');
        $this->assertStringContainsString('সন্দেহজনক', MfsMessage::findOrFail($spoofId)->note);
        $send('bKash', 'Your bKash verification code is 123456. Never share this code.')->assertJsonPath('data.status', 'ignored');
        $send('bKash', 'Cash Out Tk 500.00 to 01711111111 successful. Fee Tk 9.25. Balance Tk 990.75. TrxID 9LN7ZZZZZZ at 10/12/2026 09:59')->assertJsonPath('data.status', 'ignored');

        // Studio: খোলা (নতুন + মিলেছে), সব, খোঁজ, সারাংশ
        $this->asAdmin();
        $this->getJson(self::API.'/mfs/messages')->assertOk()->assertJsonPath('meta.total', 4);
        $this->getJson(self::API.'/mfs/messages?filter[status]=all')->assertOk()->assertJsonPath('meta.total', 6);
        $this->getJson(self::API.'/mfs/messages?filter[status]=ignored')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson(self::API.'/mfs/messages?filter[search]=73KF8G2A')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.customer.code', $rahim->code)->assertJsonPath('data.0.customer.due', 1000)->assertJsonPath('data.0.device', 'অফিসের ফোন');
        $this->getJson(self::API.'/mfs/summary')->assertOk()->assertJsonPath('data.new', 1)->assertJsonPath('data.matched', 3);

        // অনুমোদন → পেমেন্ট (তারিখ = SMS আসার সময়)
        $this->postJson(self::API."/mfs/messages/{$id}/approve", [])->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->postJson(self::API."/mfs/messages/{$id}/approve", ['customer_id' => $karim->id])->assertOk()
            ->assertJsonPath('data.status', 'approved')->assertJsonPath('data.handler', $this->admin->name)->assertJsonPath('data.match_by', 'reference');
        $payment = Payment::sole();
        $this->assertSame(['bkash', 'BLN3XYZ0QH', 500.0, $this->admin->id, $m->received_at->toDateTimeString()],
            [$payment->method, $payment->reference, (float) $payment->amount, $payment->collected_by, $payment->paid_at->toDateTimeString()]);
        $this->assertStringContainsString('পার্সোনাল bKash ইনবক্স', $payment->note);
        $this->assertSame(500.0, (float) $karim->fresh()->balance);
        $this->postJson(self::API."/mfs/messages/{$id}/approve", ['customer_id' => $karim->id])->assertStatus(409);

        // না মেলা SMS হাতে কাস্টমার বেছে; ভুয়া SMS বাতিল
        $rocketId = MfsMessage::where('wallet', 'rocket')->value('id');
        $this->postJson(self::API."/mfs/messages/{$rocketId}/approve", ['customer_id' => $rahim->id])->assertOk()->assertJsonPath('data.match_by', 'manual');
        $this->assertSame('rocket', Payment::where('reference', '1234567890')->sole()->method);
        $this->postJson(self::API."/mfs/messages/{$spoofId}/reject", [])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson(self::API."/mfs/messages/{$spoofId}/reject", ['note' => 'ভুয়া SMS'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->postJson(self::API."/mfs/messages/{$spoofId}/approve", ['customer_id' => $karim->id])->assertStatus(409);

        // অফিসে আগেই হাতে নেওয়া TrxID → duplicate; SMS টেস্টারে কিছু জমা হয় না
        $this->postJson(self::API."/customers/{$rahim->id}/payments", ['amount' => 100, 'method' => 'bkash', 'reference' => 'DUP1234567'])->assertCreated();
        $dup = 'You have received Tk 100.00 from 01811111111. Fee Tk 0.00. Balance Tk 600.00. TrxID DUP1234567 at 10/12/2026 10:00';
        $this->postJson(self::API.'/mfs/parse', ['text' => 'hello'])->assertOk()->assertJsonPath('data.parsed', null);
        $this->postJson(self::API.'/mfs/parse', ['text' => $dup, 'sender' => 'bKash'])->assertOk()->assertJsonPath('data.duplicate', true)
            ->assertJsonPath('data.customer.id', $rahim->id)->assertJsonPath('data.match_by', 'mobile')->assertJsonPath('data.trusted', true);
        $this->postJson(self::API.'/mfs/parse', ['text' => str_replace('DUP1234567', 'NEW1234567', $dup), 'sender' => '01999888777'])->assertOk()
            ->assertJsonPath('data.duplicate', false)->assertJsonPath('data.trusted', false)->assertJsonPath('data.parsed.amount', 100);
        $this->assertSame(6, MfsMessage::count());
        $this->asGuest();
        $send('bKash', $dup)->assertJsonPath('data.status', 'duplicate');

        // নিজে অনুমোদন: শুধু Ref এ মিল + অফিশিয়াল প্রেরক
        $this->settings(['inbox_auto_approve' => true])->assertOk();
        $this->asGuest();
        $send('bKash', "You have received Tk 200.00 from 01999888777. Ref {$karim->code}. Fee Tk 0.00. Balance Tk 1,700.00. TrxID AUTO000001 at 10/12/2026 10:00")
            ->assertJsonPath('data.status', 'approved');
        $auto = Payment::where('reference', 'AUTO000001')->sole();
        $this->assertSame([null, 200.0], [$auto->collected_by, (float) $auto->amount]);
        $this->assertStringContainsString('নিজে অনুমোদন', $auto->note);
        $send('bKash', 'You have received Tk 200.00 from 01811111111. Fee Tk 0.00. Balance Tk 1,900.00. TrxID AUTO000002 at 10/12/2026 10:00')
            ->assertJsonPath('data.status', 'matched'); // শুধু মোবাইলে মিল
        $send('01999888777', "You have received Tk 200.00 from 01999888777. Ref {$karim->code}. Fee Tk 0.00. Balance Tk 2,100.00. TrxID AUTO000003 at 10/12/2026 10:00")
            ->assertJsonPath('data.status', 'matched'); // ভুয়া প্রেরক
        $send('', "You have received Tk 200.00 from 01999888777. Ref {$karim->code}. Fee Tk 0.00. Balance Tk 2,100.00. TrxID AUTO000004 at 10/12/2026 10:00")
            ->assertJsonPath('data.status', 'matched'); // কে পাঠিয়েছে জানা নেই

        // নতুন টোকেন → পুরোনোটা বাতিল; ফোন বন্ধ → কিছু নেওয়া হয় না; মুছলেও SMS থাকে
        $this->asAdmin();
        $fresh = $this->postJson(self::API."/mfs/devices/{$device->id}/token")->assertOk()->json('data.token');
        $this->asGuest();
        $this->postJson('/api/v1/mfs/inbox', ['from' => 'bKash', 'text' => $bkash], ['X-Device-Token' => $token])->assertUnauthorized();
        $this->postJson('/api/v1/mfs/inbox', ['from' => 'bKash', 'text' => $bkash, 'token' => $fresh])->assertOk()->assertJsonPath('data.id', $id);
        $this->asAdmin();
        $this->putJson(self::API."/mfs/devices/{$device->id}", ['name' => 'অফিসের ফোন', 'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->asGuest();
        $this->postJson('/api/v1/mfs/inbox', ['from' => 'bKash', 'text' => $bkash], ['X-Device-Token' => $fresh])->assertUnauthorized();
        $this->asAdmin();
        $this->deleteJson(self::API."/mfs/devices/{$device->id}")->assertOk();
        $this->assertNull(MfsMessage::findOrFail($id)->mfs_device_id);
        $this->assertSame(0, MfsDevice::count());
    }

    // ── ব্রাঞ্চ, অনুমতি, সেটিংস ─────────────────────────────

    public function test_branch_scope_and_permissions(): void
    {
        config(['services.payment.test_gateway' => true]);
        $other = Branch::create(['code' => 'BR2', 'name' => 'Mirpur']);
        $otherArea = Area::create(['zone_id' => Zone::create(['branch_id' => $other->id, 'name' => 'মিরপুর'])->id, 'name' => 'সেকশন ১']);
        $karim = $this->customer('Karim', '01711111111');
        $rahim = $this->customer('Rahim', '01811111111', $otherArea);

        $this->asGuest();
        $inbox = app(MfsInbox::class);
        $sms = fn (string $from, string $trx) => $inbox->receive(null, 'bKash', "You have received Tk 100.00 from {$from}. Fee Tk 0.00. Balance Tk 100.00. TrxID {$trx} at 10/12/2026 10:00");
        [$forKarim, $forRahim, $unknown] = [$sms('01711111111', 'BRANCH0001'), $sms('01811111111', 'BRANCH0002'), $sms('01999888777', 'BRANCH0003')];
        [$karimRef] = $this->portalPay($karim, 100, 'test');
        $this->portalPay($rahim, 100, 'test');
        $karimTrx = self::trx($karimRef)->id;

        // মিরপুরের হিসাবরক্ষক: নিজের ব্রাঞ্চের কাস্টমার আর না মেলা SMS
        $this->actingAsRole('accountant', ['branch_id' => $other->id]);
        $ids = array_column($this->getJson(self::API.'/mfs/messages')->assertOk()->json('data'), 'id');
        sort($ids);
        $this->assertSame([$forRahim->id, $unknown->id], $ids);
        $this->postJson(self::API."/mfs/messages/{$forKarim->id}/approve", ['customer_id' => $karim->id])->assertNotFound();
        $this->postJson(self::API."/mfs/messages/{$unknown->id}/approve", ['customer_id' => $karim->id])->assertNotFound(); // অন্য ব্রাঞ্চের কাস্টমারে নয়
        $this->postJson(self::API."/mfs/messages/{$unknown->id}/approve", ['customer_id' => $rahim->id])->assertOk();
        $this->getJson(self::API.'/online-payments')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.customer.id', $rahim->id);
        $this->postJson(self::API."/online-payments/{$karimTrx}/verify")->assertNotFound();
        $this->getJson(self::API.'/payment-settings')->assertForbidden();
        $this->getJson(self::API.'/mfs/devices')->assertForbidden();

        // সাপোর্ট: দেখতে পারে, অনুমোদন বা যাচাই নয়
        $this->actingAsRole('support');
        $this->getJson(self::API.'/mfs/messages')->assertOk();
        $this->getJson(self::API.'/online-payments')->assertOk();
        $this->postJson(self::API."/mfs/messages/{$forKarim->id}/approve", ['customer_id' => $karim->id])->assertForbidden();
        $this->postJson(self::API."/online-payments/{$karimTrx}/verify")->assertForbidden();

        // লগিন ছাড়া পোর্টালের পেমেন্ট নয়
        $this->asGuest();
        $this->postJson('/api/v1/customer/pay', ['amount' => 100, 'gateway' => 'test'])->assertUnauthorized();
        $this->getJson(self::API.'/online-payments')->assertUnauthorized();
    }

    public function test_gateway_settings_secrets_and_validation(): void
    {
        $this->asAdmin();
        $this->getJson(self::API.'/payment-settings')->assertOk()
            ->assertJsonPath('data.settings.bkash_enabled', false)->assertJsonPath('data.settings.min_amount', 10)
            ->assertJsonPath('data.secrets.bkash_password', false)->assertJsonPath('data.configured.bkash', false)
            ->assertJsonPath('data.test_gateway', false)->assertJsonPath('data.urls.ipn', 'http://localhost/api/v1/pay/ipn/sslcommerz');
        $this->getJson(self::API.'/payment-settings?base='.urlencode(self::BASE))->assertOk()->assertJsonPath('data.urls.inbox', self::BASE.'/api/v1/mfs/inbox');

        // অর্ধেক তথ্যে চালু হয় না; সীমা উল্টো নয়
        $this->settings(['bkash_enabled' => true, 'bkash_username' => 'user'])->assertUnprocessable()->assertJsonValidationErrors('bkash_enabled');
        $this->assertFalse(GatewaySettings::get('bkash_enabled'));
        $this->settings(['min_amount' => 500, 'max_amount' => 400])->assertUnprocessable()->assertJsonValidationErrors('max_amount');

        // গোপন ঘর এনক্রিপ্ট হয়ে থাকে, API বা অডিট লগে যায় না, খালি পাঠালে আগেরটা থাকে
        $this->settings(self::BKASH + ['min_amount' => 20, 'max_amount' => 20000])->assertOk();
        $raw = DB::table('settings')->where('group', 'payment')->where('key', 'bkash_app_secret')->value('value');
        $this->assertStringNotContainsString('APPSECRET456', (string) $raw);
        $this->assertSame('APPSECRET456', GatewaySettings::secret('bkash_app_secret'));
        $content = $this->getJson(self::API.'/payment-settings')->assertOk()->assertJsonPath('data.secrets.bkash_app_secret', true)
            ->assertJsonPath('data.configured.bkash', true)->assertJsonPath('data.settings.min_amount', 20)->getContent();
        $this->assertStringNotContainsString('APPSECRET456', $content);
        $this->assertStringNotContainsString('BkashPass@123', $content);
        $this->settings(['bkash_enabled' => true, 'bkash_username' => 'sandboxTokenizedUser02', 'bkash_app_key' => 'APPKEY123', 'bkash_password' => '', 'bkash_app_secret' => null])->assertOk();
        $this->assertSame(['APPSECRET456', 'BkashPass@123'], [GatewaySettings::secret('bkash_app_secret'), GatewaySettings::secret('bkash_password')]);
        $audit = DB::table('audit_logs')->get()->toJson();
        $this->assertStringNotContainsString('APPSECRET456', $audit);
        $this->assertStringNotContainsString('BkashPass@123', $audit);

        // কাস্টমার দেখে শুধু চালু ও পূর্ণ গেটওয়ে
        $this->asGuest();
        $this->getJson('/api/v1/public/pay/options')->assertOk()
            ->assertJsonPath('data.gateways', [['name' => 'bkash', 'label' => 'bKash', 'sandbox' => true]])->assertJsonPath('data.min', 10);

        // লাইভে স্যান্ডবক্স গেটওয়ে কাস্টমার পায় না (নকল টাকায় আসল বিল শোধ)
        $this->app['env'] = 'production';
        $this->getJson('/api/v1/public/pay/options')->assertOk()->assertJsonPath('data.gateways', []);
        Setting::put('payment', 'bkash_sandbox', false);
        $this->getJson('/api/v1/public/pay/options')->assertOk()->assertJsonPath('data.gateways.0.name', 'bkash');
        Setting::put('payment', 'bkash_sandbox', true);
        $this->app['env'] = 'testing';

        // এক ব্রাঞ্চের ইউজার পুরো কোম্পানির গেটওয়ে বা SMS এর ফোন বদলাতে পারে না
        $this->actingAsRole('admin', ['branch_id' => $this->branch->id]);
        $this->putJson(self::API.'/payment-settings', [])->assertForbidden();
        $this->postJson(self::API.'/mfs/devices', ['name' => 'ফোন'])->assertForbidden();

        // bKash এর "টেস্ট" বোতাম: টোকেন নেওয়া যায় কি না
        $bk = [];
        $this->fakeBkash($bk);
        $this->asAdmin();
        $this->postJson(self::API.'/payment-settings/test/bkash')->assertOk()->assertJsonPath('message', 'bKash এ সংযোগ ঠিক আছে (স্যান্ডবক্স)');
        $bk['grant_fail'] = true;
        $this->postJson(self::API.'/payment-settings/test/bkash')->assertUnprocessable()->assertJsonPath('message', 'bKash: Invalid App Key');
        $this->postJson(self::API.'/payment-settings/test/sslcommerz')->assertStatus(409);
    }
}
