<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\CustomerDevice;
use App\Modules\Inventory\Models\InventorySerial;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * ইনস্টলেশন ও কাস্টমারের ডিভাইস: গুদাম/টেকনিশিয়ানের হাত থেকে মাল কাস্টমারের লাইনে (ক্যাবল কত মিটার, ONU/রাউটার),
 * ডিভাইস ফেরত (ভালো → গুদামে, নষ্ট → নষ্টের হিসাবে), হারানো, আর আগে থেকে কাস্টমারের কাছে থাকা ডিভাইস লিখে রাখা।
 */
class DeviceService
{
    public function __construct(private StockService $stock, private BillingService $billing) {}

    /**
     * @param  array{warehouse_id: int, customer_service_id?: ?int, ownership?: string, deposit?: float, deposit_to_bill?: bool, monthly_rent?: float,
     *   ticket_id?: ?int, note?: ?string, items: list<array{product_id: int, quantity: float, serial_ids?: list<int>}>}  $data
     * @return list<CustomerDevice>
     */
    public function install(Customer $customer, Warehouse $warehouse, array $data): array
    {
        return DB::transaction(function () use ($customer, $warehouse, $data) {
            $products = Product::whereIn('id', array_column($data['items'], 'product_id'))->get()->keyBy('id');
            $ownership = $data['ownership'] ?? 'free';
            $batch = (string) Str::uuid();
            $devices = [];
            foreach ($data['items'] as $row) {
                $product = $products->get((int) $row['product_id']) ?? throw ValidationException::withMessages(['items' => 'প্রোডাক্ট পাওয়া যায়নি']);
                $out = $this->stock->remove($warehouse, $product, (float) $row['quantity'], 'install',
                    ['customer_id' => $customer->id, 'ticket_id' => $data['ticket_id'] ?? null, 'work_order_id' => $data['work_order_id'] ?? null, 'batch' => $batch, 'note' => $data['note'] ?? null],
                    $row['serial_ids'] ?? [], 'installed');
                foreach ($out['serials'] as $serial) {
                    $devices[] = $this->device($customer, $product, $serial, $data + ['ownership' => $ownership]);
                }
            }
            // জামানত একবারই (প্রথম ডিভাইসে), চাইলে বিলে যোগ
            if ($devices && ($data['deposit'] ?? 0) > 0) {
                $devices[0]->update(['deposit' => round((float) $data['deposit'], 2), 'deposit_source' => ($data['deposit_to_bill'] ?? false) ? 'bill' : 'cash']);
                if ($data['deposit_to_bill'] ?? false) {
                    $this->billing->manualInvoice($customer, [['ডিভাইসের জামানত — '.$devices[0]->product->name, round((float) $data['deposit'], 2), 'deposit']], Date::today(), 0, 'ডিভাইসের জামানত');
                }
            }
            AuditLogger::log('stock_installed', $customer, [], ['customer' => $customer->code, 'items' => count($data['items']), 'devices' => count($devices)]);

            return $devices;
        });
    }

    /** আগে থেকে কাস্টমারের কাছে আছে (স্টক থেকে যায়নি) — যেমন পুরোনো কাস্টমারের ONU লিখে রাখা */
    public function record(Customer $customer, Product $product, array $data): CustomerDevice
    {
        return DB::transaction(function () use ($customer, $product, $data) {
            if (! $product->track_serial) {
                throw ValidationException::withMessages(['product_id' => 'শুধু সিরিয়ালের প্রোডাক্ট (ONU, রাউটার) ডিভাইস হিসেবে লেখা যায়']);
            }
            $serialNo = trim((string) $data['serial']);
            if (InventorySerial::where('product_id', $product->id)->where('serial', $serialNo)->exists()) {
                throw ValidationException::withMessages(['serial' => "সিরিয়াল {$serialNo} আগেই সিস্টেমে আছে — স্টক থেকে বসান"]);
            }
            $serial = InventorySerial::create(['product_id' => $product->id, 'serial' => $serialNo,
                'mac' => ! empty($data['mac']) ? StockService::mac($data['mac']) : null, 'status' => 'installed', 'customer_id' => $customer->id,
                'unit_cost' => 0, 'note' => 'আগে থেকে কাস্টমারের কাছে']);
            $device = $this->device($customer, $product, $serial, $data);
            if (($data['deposit'] ?? 0) > 0) {
                $device->update(['deposit' => round((float) $data['deposit'], 2), 'deposit_source' => 'old']); // আগে থেকেই জমা ছিল
            }

            return $device;
        });
    }

    /**
     * ফেরত: ভালো হলে গুদামে (আবার ব্যবহার করা যায়), নষ্ট হলে গুদামে এসে নষ্টের হিসাবে।
     *
     * @param  ?string  $refundTo  জামানত: cash = টাকা ফেরত, balance = কাস্টমারের বকেয়া/অগ্রিমে, forfeit = কেটে রাখা; null = এখনো ফেরত হয়নি
     */
    public function returnDevice(CustomerDevice $device, Warehouse $warehouse, bool $damaged, ?string $refundTo, ?string $note, ?int $refundAccountId = null): CustomerDevice
    {
        return DB::transaction(function () use ($device, $warehouse, $damaged, $refundTo, $note, $refundAccountId) {
            $device = CustomerDevice::with(['product', 'serial'])->lockForUpdate()->findOrFail($device->id);
            if ($device->status !== 'installed') {
                throw new ConflictHttpException('ডিভাইসটি আগেই ফেরত বা হারানো');
            }
            if ($device->ownership === 'sold') {
                throw new ConflictHttpException('বিক্রি করা ডিভাইস কাস্টমারের — ফেরত নিতে বিক্রি বাতিল করুন');
            }
            if ($device->serial) {
                $batch = (string) Str::uuid();
                $ctx = ['ref_type' => 'customer_device', 'ref_id' => $device->id, 'customer_id' => $device->customer_id, 'batch' => $batch, 'note' => $note];
                $this->stock->add($warehouse, $device->product, 1, 'customer_return', $ctx, $device->serial->unit_cost, [$device->serial]);
                if ($damaged) {
                    $this->stock->remove($warehouse, $device->product, 1, 'damage', $ctx, [$device->serial->id], 'damaged');
                    $device->serial->update(['warehouse_id' => $warehouse->id]);
                }
            }
            $device->update(['status' => 'returned', 'returned_at' => now(),
                'note' => trim(($device->note ? $device->note.' · ' : '').($damaged ? 'নষ্ট অবস্থায় ফেরত' : 'ফেরত').($note ? ": {$note}" : ''))]);
            $this->settleDeposit($device, $refundTo, $refundAccountId);

            return $device;
        });
    }

    /** $keepDeposit = হারানো ডিভাইসের জামানত কেটে রাখা (অন্যান্য আয়) */
    public function lost(CustomerDevice $device, string $note, bool $keepDeposit = false): CustomerDevice
    {
        return DB::transaction(function () use ($device, $note, $keepDeposit) {
            $device = CustomerDevice::with('serial')->lockForUpdate()->findOrFail($device->id);
            if ($device->status !== 'installed') {
                throw new ConflictHttpException('ডিভাইসটি আগেই ফেরত বা হারানো');
            }
            if ($device->ownership === 'sold') {
                throw new ConflictHttpException('বিক্রি করা ডিভাইস কাস্টমারের, তাই হারানো হিসেবে লেখা যায় না');
            }
            $device->serial?->update(['status' => 'lost']);
            $device->update(['status' => 'lost', 'returned_at' => now(), 'note' => trim(($device->note ? $device->note.' · ' : '')."হারানো: {$note}")]);
            $this->settleDeposit($device, $keepDeposit ? 'forfeit' : null);

            return $device;
        });
    }

    /** ফেরত আসা বা হারানো ডিভাইসের জামানতের হিসাব শেষ করা (আগে না হয়ে থাকলে পরে আলাদা করেও) */
    public function refundDeposit(CustomerDevice $device, string $to, ?int $accountId): CustomerDevice
    {
        return DB::transaction(function () use ($device, $to, $accountId) {
            $device = CustomerDevice::lockForUpdate()->findOrFail($device->id);
            if ($device->status === 'installed' || $device->deposit <= 0 || $device->deposit_refunded) {
                throw new ConflictHttpException('এই ডিভাইসে ফেরত দেওয়ার মতো জামানত নেই');
            }
            $this->settleDeposit($device, $to, $accountId);

            return $device;
        });
    }

    private function settleDeposit(CustomerDevice $device, ?string $to, ?int $accountId = null): void
    {
        if (! $to || $device->deposit <= 0 || $device->deposit_refunded) {
            return;
        }
        if ($to === 'balance') {
            $this->billing->pay(Customer::withoutGlobalScopes()->findOrFail($device->customer_id), $device->deposit, 'deposit', Auth::guard('web')->id(),
                note: 'ডিভাইসের জামানত সমন্বয়');
        }
        $device->update(['deposit_refunded' => true, 'refund_to' => $to, 'refund_account_id' => $to === 'cash' ? $accountId : null]);
    }

    private function device(Customer $customer, Product $product, InventorySerial $serial, array $data): CustomerDevice
    {
        $ownership = in_array($data['ownership'] ?? 'free', ['free', 'rent'], true) ? ($data['ownership'] ?? 'free') : 'free';
        if (! empty($data['customer_service_id']) && ! $customer->services()->whereKey($data['customer_service_id'])->exists()) {
            throw ValidationException::withMessages(['customer_service_id' => 'কানেকশনটি এই কাস্টমারের নয়']);
        }

        return CustomerDevice::create([
            'customer_id' => $customer->id, 'customer_service_id' => $data['customer_service_id'] ?? null, 'product_id' => $product->id,
            'inventory_serial_id' => $serial->id, 'ownership' => $ownership, 'monthly_rent' => $ownership === 'rent' ? round((float) ($data['monthly_rent'] ?? 0), 2) : 0,
            'status' => 'installed', 'installed_at' => now(), 'installed_by' => Auth::guard('web')->id(), 'note' => $data['note'] ?? null,
        ]);
    }
}
