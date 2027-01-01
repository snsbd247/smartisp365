<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Accounts\Models\VendorBill;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\PurchaseOrder;
use App\Modules\Inventory\Models\PurchaseOrderItem;
use App\Modules\Inventory\Models\Vendor;
use App\Modules\Inventory\Models\VendorPayment;
use App\Modules\Inventory\Models\VendorTransaction;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * পারচেজ: অর্ডার → মাল গ্রহণ (একবারে বা ভাগে) → সাপ্লায়ারের পাওনা বাড়ে → পেমেন্টে কমে।
 * পাওনা হিসাব হয় যতটুকু মাল এসেছে তার দামে (অর্ডারের পুরো দামে নয়)। মাল ছাড়া বিলও (Upstream ব্যান্ডউইথ) এখানে।
 * লেজারের প্রতিটা সারি থেকে জার্নাল হয় (Accounts/AutoPoster)।
 */
class PurchaseService
{
    public function __construct(private StockService $stock) {}

    /** @param  array{vendor_id: int, warehouse_id: int, date: string, items: list<array{product_id: int, quantity: float, unit_price: float}>, vendor_bill_no?: ?string, note?: ?string}  $data */
    public function create(array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($data) {
            $order = PurchaseOrder::create([
                'vendor_id' => $data['vendor_id'], 'warehouse_id' => $data['warehouse_id'], 'date' => $data['date'], 'status' => 'ordered',
                'vendor_bill_no' => $data['vendor_bill_no'] ?? null, 'supplier_challan_no' => $data['supplier_challan_no'] ?? null,
                'vat_amount' => round((float) ($data['vat_amount'] ?? 0), 2), 'note' => $data['note'] ?? null, 'created_by' => Auth::guard('web')->id(),
            ]);
            $order->update(['po_no' => sprintf('PO-%s-%06d', now()->format('ym'), $order->id)]);
            $this->putItems($order, $data['items']);
            AuditLogger::log('created', $order, [], ['po_no' => $order->po_no, 'total' => $order->total]);

            return $order;
        });
    }

    /** শুধু মাল আসার আগে বদলানো যায় */
    public function update(PurchaseOrder $order, array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $data) {
            $order = PurchaseOrder::lockForUpdate()->findOrFail($order->id);
            if ($order->status !== 'ordered' || $order->received_total > 0) {
                throw new ConflictHttpException('মাল আসা শুরু হয়েছে, তাই অর্ডার আর বদলানো যায় না');
            }
            $order->update(array_intersect_key($data, array_flip(['vendor_id', 'warehouse_id', 'date', 'vendor_bill_no', 'supplier_challan_no', 'vat_amount', 'note'])));
            $order->items()->delete();
            $this->putItems($order, $data['items']);

            return $order;
        });
    }

    /**
     * মাল গ্রহণ
     *
     * @param  list<array{item_id: int, quantity: float, serials?: list<array{serial: string, mac?: ?string}>}>  $lines
     */
    public function receive(PurchaseOrder $order, array $lines, ?CarbonInterface $date = null): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $lines, $date) {
            $order = PurchaseOrder::with('items.product', 'warehouse')->lockForUpdate()->findOrFail($order->id);
            if (! in_array($order->status, ['ordered', 'partial'], true)) {
                throw new ConflictHttpException('এই অর্ডারের মাল আর নেওয়া যায় না');
            }
            $value = 0.0;
            foreach ($lines as $line) {
                $qty = round((float) $line['quantity'], 2);
                if ($qty <= 0) {
                    continue;
                }
                /** @var PurchaseOrderItem|null $item */
                $item = $order->items->firstWhere('id', (int) $line['item_id']);
                if (! $item) {
                    throw ValidationException::withMessages(['items' => 'অর্ডারে এই প্রোডাক্ট নেই']);
                }
                if ($qty > $item->remaining() + 0.001) {
                    throw ValidationException::withMessages(['items' => "{$item->product->name}: বাকি আছে {$item->remaining()}, এর বেশি নেওয়া যায় না"]);
                }
                $this->stock->add($order->warehouse, $item->product, $qty, 'purchase',
                    ['ref_type' => 'purchase_order', 'ref_id' => $order->id, 'purchase_order_id' => $order->id, 'note' => $order->po_no],
                    $item->unit_price, $line['serials'] ?? []);
                $item->update(['received_qty' => round($item->received_qty + $qty, 2)]);
                $value += $qty * $item->unit_price;
            }
            if ($value <= 0) {
                throw ValidationException::withMessages(['items' => 'কোনো মাল নেওয়া হয়নি']);
            }
            $value = round($value, 2);
            $order->items->each->refresh();
            $done = $order->items->every(fn (PurchaseOrderItem $i) => $i->remaining() <= 0.001);
            $order->update(['received_total' => round($order->received_total + $value, 2), 'status' => $done ? 'received' : 'partial']);
            $this->post($order->vendor, 'purchase', 0, $value, $date ?? Date::today(), 'purchase_order', $order->id, "মাল গ্রহণ {$order->po_no}");
            AuditLogger::log('purchase_received', $order, [], ['po_no' => $order->po_no, 'value' => $value]);

            return $order;
        });
    }

    /** কোনো মাল না এলে বাতিল; কিছু এলে বাকিটা বন্ধ (আর আসবে না) */
    public function cancel(PurchaseOrder $order, string $reason): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $reason) {
            $order = PurchaseOrder::lockForUpdate()->findOrFail($order->id);
            if (! in_array($order->status, ['ordered', 'partial'], true)) {
                throw new ConflictHttpException('এই অর্ডার আগেই শেষ বা বাতিল');
            }
            $status = $order->received_total > 0 ? 'received' : 'cancelled';
            $order->update(['status' => $status, 'note' => trim(($order->note ? $order->note.' · ' : '').($status === 'cancelled' ? 'বাতিল: ' : 'বাকি মাল আসবে না: ').$reason)]);
            AuditLogger::log('purchase_cancelled', $order, [], ['po_no' => $order->po_no, 'reason' => $reason]);

            return $order;
        });
    }

    public function pay(Vendor $vendor, array $data): VendorPayment
    {
        return DB::transaction(function () use ($vendor, $data) {
            $payment = VendorPayment::create([
                'vendor_id' => $vendor->id, 'purchase_order_id' => $data['purchase_order_id'] ?? null, 'date' => $data['date'], 'amount' => round((float) $data['amount'], 2),
                'method' => $data['method'], 'money_account_id' => $data['money_account_id'] ?? null, 'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'created_by' => Auth::guard('web')->id(),
            ]);
            $this->post($vendor, 'payment', $payment->amount, 0, Date::parse($data['date']), 'vendor_payment', $payment->id,
                'পেমেন্ট'.($payment->reference ? " ({$payment->reference})" : ''));

            return $payment;
        });
    }

    /** ভুল পেমেন্ট বাতিল: পাওনা আবার বাড়ে */
    public function voidPayment(VendorPayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason) {
            $payment = VendorPayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'void') {
                throw new ConflictHttpException('পেমেন্টটি আগেই বাতিল');
            }
            $payment->update(['status' => 'void', 'void_reason' => $reason]);
            $this->post($payment->vendor, 'payment_void', 0, $payment->amount, Date::today(), 'vendor_payment', $payment->id, "পেমেন্ট বাতিল: {$reason}");
        });
    }

    /** মাল ছাড়া বিল (ব্যান্ডউইথ, ভাড়া, সার্ভিস): পাওনা বাড়ে, খরচের খাতে ওঠে */
    public function bill(Vendor $vendor, array $data, bool $auto = false): VendorBill
    {
        return DB::transaction(function () use ($vendor, $data, $auto) {
            $bill = VendorBill::create(['vendor_id' => $vendor->id, 'account_id' => $data['account_id'], 'bill_no' => $data['bill_no'] ?? null, 'date' => $data['date'],
                'supplier_challan_no' => $data['supplier_challan_no'] ?? null,
                'month' => $data['month'] ?? null, 'amount' => round((float) $data['amount'], 2), 'vat_amount' => round((float) ($data['vat_amount'] ?? 0), 2),
                'note' => $data['note'] ?? null, 'is_auto' => $auto,
                'created_by' => Auth::guard('web')->id()]);
            $this->post($vendor, 'bill', 0, $bill->amount, Date::parse($data['date']), 'vendor_bill', $bill->id,
                'বিল'.($bill->bill_no ? " {$bill->bill_no}" : '').($bill->month ? " ({$bill->month->format('m-Y')})" : '').($bill->note ? ": {$bill->note}" : ''));

            return $bill;
        });
    }

    public function cancelBill(VendorBill $bill, string $reason): void
    {
        DB::transaction(function () use ($bill, $reason) {
            $bill = VendorBill::lockForUpdate()->findOrFail($bill->id);
            if ($bill->status !== 'active') {
                throw new ConflictHttpException('বিলটি আগেই বাতিল');
            }
            $bill->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
            $this->post($bill->vendor, 'bill_cancel', $bill->amount, 0, Date::today(), 'vendor_bill', $bill->id, "বিল বাতিল: {$reason}");
        });
    }

    /** নতুন সাপ্লায়ারের শুরুর পাওনা */
    public function opening(Vendor $vendor, float $amount): void
    {
        if (abs($amount) < 0.005) {
            return;
        }
        DB::transaction(fn () => $this->post($vendor, 'opening', $amount < 0 ? -$amount : 0, max(0, $amount), Date::today(), null, null, 'শুরুর পাওনা'));
    }

    /** সাপ্লায়ারের লেজারে এক লাইন; balance + = আমরা দেব */
    private function post(Vendor $vendor, string $type, float $debit, float $credit, CarbonInterface $date, ?string $refType, ?int $refId, string $note): void
    {
        $vendor = Vendor::lockForUpdate()->findOrFail($vendor->id);
        $balance = round($vendor->balance + $credit - $debit, 2);
        $vendor->forceFill(['balance' => $balance])->saveQuietly();
        VendorTransaction::create(['vendor_id' => $vendor->id, 'date' => $date, 'type' => $type, 'ref_type' => $refType, 'ref_id' => $refId,
            'debit' => round($debit, 2), 'credit' => round($credit, 2), 'balance_after' => $balance, 'note' => $note, 'created_by' => Auth::guard('web')->id()]);
    }

    private function putItems(PurchaseOrder $order, array $items): void
    {
        $products = Product::whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');
        $total = 0.0;
        foreach ($items as $row) {
            $product = $products->get((int) $row['product_id']) ?? throw ValidationException::withMessages(['items' => 'প্রোডাক্ট পাওয়া যায়নি']);
            $qty = round((float) $row['quantity'], 2);
            if ($product->track_serial && abs($qty - round($qty)) > 0.001) {
                throw ValidationException::withMessages(['items' => "{$product->name}: সিরিয়ালের প্রোডাক্ট পুরো সংখ্যায় কিনতে হয়"]);
            }
            $amount = round($qty * (float) $row['unit_price'], 2);
            $order->items()->create(['product_id' => $product->id, 'quantity' => $qty, 'unit_price' => round((float) $row['unit_price'], 2), 'amount' => $amount]);
            $total += $amount;
        }
        $order->update(['total' => round($total, 2)]);
    }
}
