<?php

namespace App\Modules\Network\Services;

use App\Modules\Network\Models\HotspotVoucher;
use App\Modules\Network\Models\HotspotVoucherBatch;
use App\Modules\Network\Models\HotspotVoucherSale;
use App\Modules\Network\Models\Router;
use App\Modules\Notification\Services\SmsService;
use App\Modules\Package\Models\Package;
use App\Modules\Payment\Models\GatewayTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Hotspot ভাউচার: তৈরি, দোকানে বা কাউন্টারে বিক্রি, অনলাইনে বিক্রি */
class VoucherService
{
    /** 0/O, 1/I/L এর মতো গুলিয়ে যাওয়া অক্ষর নেই */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const LENGTH = 8;

    public function __construct(private SmsService $sms) {}

    public function generate(array $data, ?int $userId): HotspotVoucherBatch
    {
        $package = self::package($data['package_id']);

        return DB::transaction(function () use ($data, $package, $userId) {
            $batch = HotspotVoucherBatch::create($data + ['price' => $package->price, 'created_by' => $userId]);
            $now = now();
            $rows = array_map(fn ($code) => ['code' => $code, 'package_id' => $package->id, 'router_id' => $batch->router_id, 'batch_id' => $batch->id,
                'price' => $batch->price, 'status' => 'unused', 'sync_status' => 'pending', 'created_at' => $now, 'updated_at' => $now],
                self::codes($batch->quantity, (string) $batch->prefix));
            foreach (array_chunk($rows, 500) as $chunk) {
                HotspotVoucher::insert($chunk);
            }
            RouterSync::dispatch($batch->router_id);

            return $batch;
        });
    }

    /** হাতে বিক্রি: নির্দিষ্ট ভাউচার, অথবা এক ব্যাচের প্রথম কয়েকটা */
    public function sell(array $data, ?int $userId): HotspotVoucherSale
    {
        return DB::transaction(function () use ($data, $userId) {
            $query = HotspotVoucher::where('status', 'unused')->whereNull('sale_id')->whereIn('router_id', Router::select('id'));
            empty($data['ids']) ? $query->where('batch_id', $data['batch_id'])->orderBy('id')->limit($data['quantity']) : $query->whereIn('id', $data['ids']);
            $vouchers = $query->lockForUpdate()->get();
            $wanted = empty($data['ids']) ? (int) $data['quantity'] : count(array_unique($data['ids']));
            if ($vouchers->count() !== $wanted) {
                throw ValidationException::withMessages([empty($data['ids']) ? 'quantity' : 'ids' => "অবিক্রীত ভাউচার আছে {$vouchers->count()} টা"]);
            }

            return $this->record($vouchers->modelKeys(), [
                'amount' => $data['amount'] ?? $vouchers->sum('price'), 'method' => $data['method'] ?? 'cash', 'money_account_id' => $data['money_account_id'] ?? null,
                'buyer_name' => $data['buyer_name'] ?? null, 'buyer_mobile' => $data['buyer_mobile'] ?? null, 'note' => $data['note'] ?? null,
                'branch_id' => Router::withoutGlobalScopes()->whereKey($vouchers->first()->router_id)->value('branch_id'), 'created_by' => $userId,
            ]);
        });
    }

    /** অনলাইন পেমেন্ট সফল → নতুন ভাউচার, SMS এ কোড (OnlinePaymentService::complete এর transaction এর ভেতরে) */
    public function sellOnline(GatewayTransaction $trx): HotspotVoucher
    {
        $meta = $trx->meta['hotspot'];
        $package = Package::withTrashed()->findOrFail($meta['package_id']);
        $voucher = HotspotVoucher::create(['code' => self::codes(1)[0], 'package_id' => $package->id, 'router_id' => $meta['router_id'],
            'price' => $trx->amount, 'status' => 'unused', 'sync_status' => 'pending']);
        $this->record([$voucher->id], ['amount' => $trx->amount, 'method' => $trx->gateway, 'buyer_mobile' => $meta['mobile'], 'gateway_transaction_id' => $trx->id,
            'branch_id' => Router::withoutGlobalScopes()->whereKey($meta['router_id'])->value('branch_id')]);
        RouterSync::dispatch($voucher->router_id);
        if ($template = SmsService::template('hotspot_code')) {
            $body = SmsService::fill($template->body, ['wifi_code' => $voucher->code, 'package' => $package->name]);
            DB::afterCommit(fn () => $this->sms->send($meta['mobile'], $body, ['template_key' => 'hotspot_code']));
        }

        return $voucher;
    }

    public static function package(int $id): Package
    {
        $package = Package::where('connection_type', 'hotspot')->where('status', 'active')->find($id);
        if (! $package) {
            throw ValidationException::withMessages(['package_id' => 'Hotspot প্যাকেজ বাছুন']);
        }
        if ($package->validity_unit === 'month') {
            throw ValidationException::withMessages(['package_id' => 'ভাউচারের প্যাকেজের মেয়াদ ঘণ্টা বা দিনে হতে হবে']);
        }

        return $package;
    }

    private function record(array $voucherIds, array $fields): HotspotVoucherSale
    {
        $sale = HotspotVoucherSale::create($fields + ['sale_no' => 'TMP'.bin2hex(random_bytes(8)), 'quantity' => count($voucherIds), 'date' => today()]);
        $sale->forceFill(['sale_no' => 'HV-'.now()->format('ym').'-'.str_pad((string) $sale->id, 4, '0', STR_PAD_LEFT)])->saveQuietly();
        HotspotVoucher::whereIn('id', $voucherIds)->update(['sale_id' => $sale->id, 'status' => 'sold']);

        return $sale;
    }

    /** @return list<string> */
    private static function codes(int $count, string $prefix = ''): array
    {
        $codes = [];
        while (count($codes) < $count) {
            $new = [];
            for ($i = count($codes); $i < $count; $i++) {
                $code = strtoupper($prefix);
                for ($c = 0; $c < self::LENGTH; $c++) {
                    $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
                }
                $new[$code] = true;
            }
            foreach (array_chunk(array_keys($new), 500) as $chunk) {
                $used = HotspotVoucher::whereIn('code', $chunk)->pluck('code')->all();
                $codes += array_fill_keys(array_diff($chunk, $used), true);
            }
        }

        return array_map(strval(...), array_keys($codes));
    }
}
