<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\CustomerDevice;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductSale;
use App\Modules\Inventory\Models\ProductSaleItem;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * কাস্টমার বা বাইরের কারও কাছে প্রোডাক্ট বিক্রি (ফাইবার ক্যাবল, রাউটার, CAT-6 ...)।
 * paid = এখনই নগদ (কোন হিসাবে: money_account_id, না দিলে মাধ্যম অনুযায়ী; জার্নাল AutoPoster এ); বাকিটা (due) কাস্টমারের আলাদা বিল হয় (item_type product),
 * তাই কাস্টমার লেজারে ওঠে আর পরের পেমেন্টে শোধ হয়। ডিভাইস (ONU/রাউটার) বিক্রি হলে কাস্টমারের ডিভাইস তালিকায় "বিক্রি" হিসেবে যায়।
 */
class SaleService
{
    public function __construct(private StockService $stock, private BillingService $billing) {}

    /**
     * @param  array{customer_id?: ?int, buyer_name?: ?string, buyer_mobile?: ?string, warehouse_id: int, date: string, discount?: float, paid: float,
     *   method?: ?string, note?: ?string, customer_service_id?: ?int, items: list<array{product_id: int, quantity: float, unit_price: float, serial_ids?: list<int>}>}  $data
     */
    public function sell(array $data): ProductSale
    {
        return DB::transaction(function () use ($data) {
            $customer = isset($data['customer_id']) ? Customer::findOrFail($data['customer_id']) : null;
            $warehouse = Warehouse::findOrFail($data['warehouse_id']);
            if (! empty($data['customer_service_id']) && ! $customer?->services()->whereKey($data['customer_service_id'])->exists()) {
                throw ValidationException::withMessages(['customer_service_id' => 'কানেকশনটি এই কাস্টমারের নয়']);
            }
            $products = Product::whereIn('id', array_column($data['items'], 'product_id'))->get()->keyBy('id');
            $subtotal = round(array_sum(array_map(fn ($i) => (float) $i['quantity'] * (float) $i['unit_price'], $data['items'])), 2);
            $discount = round(min((float) ($data['discount'] ?? 0), $subtotal), 2);
            $total = round($subtotal - $discount, 2);
            $paid = round((float) $data['paid'], 2);
            if ($paid > $total + 0.001) {
                throw ValidationException::withMessages(['paid' => 'মোটের বেশি নেওয়া যায় না']);
            }
            $due = round($total - $paid, 2);
            if ($due > 0 && ! $customer) {
                throw ValidationException::withMessages(['paid' => 'বাকি রাখতে হলে কাস্টমার বাছুন (বিলে যোগ হবে); বাইরের ক্রেতার কাছে পুরো টাকা নিন']);
            }

            $sale = ProductSale::create([
                'customer_id' => $customer?->id, 'buyer_name' => $customer ? null : ($data['buyer_name'] ?? null), 'buyer_mobile' => $customer ? null : ($data['buyer_mobile'] ?? null),
                'warehouse_id' => $warehouse->id, 'date' => $data['date'], 'subtotal' => $subtotal, 'discount' => $discount, 'total' => $total,
                'paid' => $paid, 'due' => $due, 'method' => $paid > 0 ? ($data['method'] ?? 'cash') : null,
                'money_account_id' => $paid > 0 ? ($data['money_account_id'] ?? null) : null, 'note' => $data['note'] ?? null,
                'status' => 'completed', 'created_by' => Auth::guard('web')->id(),
            ]);
            $sale->update(['sale_no' => sprintf('SL-%s-%06d', now()->format('ym'), $sale->id)]);

            $cost = 0.0;
            $names = [];
            foreach ($data['items'] as $row) {
                $product = $products->get((int) $row['product_id']) ?? throw ValidationException::withMessages(['items' => 'প্রোডাক্ট পাওয়া যায়নি']);
                $qty = round((float) $row['quantity'], 2);
                $price = round((float) $row['unit_price'], 2);
                $out = $this->stock->remove($warehouse, $product, $qty, 'sale',
                    ['ref_type' => 'product_sale', 'ref_id' => $sale->id, 'customer_id' => $customer?->id, 'note' => $sale->sale_no], $row['serial_ids'] ?? [], 'sold');
                $cost += $out['cost'];
                $names[] = $product->name.($qty != 1 ? " × {$qty}" : '');
                if ($out['serials']) {
                    foreach ($out['serials'] as $serial) {
                        ProductSaleItem::create(['product_sale_id' => $sale->id, 'product_id' => $product->id, 'inventory_serial_id' => $serial->id,
                            'quantity' => 1, 'unit_price' => $price, 'cost_price' => $serial->unit_cost, 'amount' => $price]);
                        if ($customer) {
                            CustomerDevice::create(['customer_id' => $customer->id, 'customer_service_id' => $data['customer_service_id'] ?? null, 'product_id' => $product->id,
                                'inventory_serial_id' => $serial->id, 'ownership' => 'sold', 'status' => 'installed', 'installed_at' => now(),
                                'installed_by' => Auth::guard('web')->id(), 'product_sale_id' => $sale->id]);
                        }
                    }
                } else {
                    ProductSaleItem::create(['product_sale_id' => $sale->id, 'product_id' => $product->id, 'quantity' => $qty, 'unit_price' => $price,
                        'cost_price' => $qty > 0 ? round($out['cost'] / $qty, 2) : 0, 'amount' => round($qty * $price, 2)]);
                }
            }

            $invoice = null;
            if ($due > 0) {
                $invoice = $this->billing->manualInvoice($customer, [["প্রোডাক্ট বিক্রি {$sale->sale_no}: ".mb_substr(implode(', ', $names), 0, 200), $due, 'product']],
                    Date::today(), 0, "বিক্রি {$sale->sale_no}");
            }
            $sale->update(['cost_total' => round($cost, 2), 'invoice_id' => $invoice?->id, 'due' => $invoice ? $invoice->total : 0]);
            AuditLogger::log('product_sold', $sale, [], ['sale_no' => $sale->sale_no, 'total' => $total, 'customer' => $customer?->code]);

            return $sale;
        });
    }

    /** বাতিল: মাল গুদামে ফেরে, বিলে যোগ হয়ে থাকলে সেই বিল বাতিল (তার আগে বিলের টাকা নেওয়া হলে বাতিল হয় না) */
    public function cancel(ProductSale $sale, string $reason): ProductSale
    {
        return DB::transaction(function () use ($sale, $reason) {
            $sale = ProductSale::with(['items.product', 'items.serial', 'warehouse'])->lockForUpdate()->findOrFail($sale->id);
            if ($sale->status !== 'completed') {
                throw new ConflictHttpException('বিক্রিটি আগেই বাতিল');
            }
            $invoice = $sale->invoice_id ? Invoice::withoutGlobalScopes()->find($sale->invoice_id) : null;
            if ($invoice && $invoice->paid > 0) {
                throw new ConflictHttpException("বিল {$invoice->number} এ টাকা জমা হয়েছে — আগে সেই পেমেন্ট বাতিল করুন");
            }
            if ($invoice && in_array($invoice->status, Invoice::OPEN, true)) {
                $this->billing->cancelInvoice($invoice, "বিক্রি {$sale->sale_no} বাতিল: {$reason}");
            }
            foreach ($sale->items as $item) {
                $ctx = ['ref_type' => 'product_sale', 'ref_id' => $sale->id, 'customer_id' => $sale->customer_id, 'note' => "বাতিল {$sale->sale_no}"];
                $this->stock->add($sale->warehouse, $item->product, $item->quantity, 'sale_cancel', $ctx, $item->cost_price, $item->serial ? [$item->serial] : []);
            }
            CustomerDevice::where('product_sale_id', $sale->id)->where('status', 'installed')->update(['status' => 'returned', 'returned_at' => now(), 'note' => 'বিক্রি বাতিল']);
            $sale->update(['status' => 'cancelled', 'cancel_reason' => $reason, 'cancelled_at' => now()]); // নগদ নেওয়া থাকলে জার্নালে উল্টো এন্ট্রি (AutoPoster)
            AuditLogger::log('product_sale_cancelled', $sale, [], ['sale_no' => $sale->sale_no, 'reason' => $reason]);

            return $sale;
        });
    }
}
