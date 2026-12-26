<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Models\MoneyAccount;
use App\Modules\Accounts\Models\VendorBill;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Billing\Models\CustomerTransaction;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\Setting;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Models\ResellerTransaction;
use App\Modules\Inventory\Models\CustomerDevice;
use App\Modules\Inventory\Models\ProductSale;
use App\Modules\Inventory\Models\PurchaseOrder;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\VendorPayment;
use App\Modules\Inventory\Models\VendorTransaction;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Network\Models\HotspotVoucherSale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * অটো জার্নাল (architecture.md §৭ ট): কাস্টমার, রিসেলার ও সাপ্লায়ারের লেজার, স্টক মুভমেন্ট, মাল বিক্রির নগদ আর ডিভাইসের জামানত থেকে।
 * লেজারের প্রতিটা সারির একটা এন্ট্রি, তাই "কাস্টমারের কাছে পাওনা" খাত সবসময় সব কাস্টমারের ব্যালেন্সের যোগফল।
 * কাজ শেষ হওয়ার (commit) পরে লেখে; ভুল হলে কাজ আটকায় না, accounts:sync পরে আবার চেষ্টা করে।
 */
class AutoPoster
{
    /** যে সারি থেকে জার্নাল হয় → settings এ কোন পর্যন্ত দেখা হয়েছে তার নাম */
    public const SOURCES = [
        'customer' => CustomerTransaction::class, 'reseller' => ResellerTransaction::class, 'vendor' => VendorTransaction::class,
        'stock' => StockMovement::class, 'sale' => ProductSale::class, 'device' => CustomerDevice::class,
        'hotspot' => HotspotVoucherSale::class,
    ];

    /** বিলের লাইনের ধরন → আয়ের খাত */
    private const INVOICE_ITEMS = ['monthly' => 'internet_income', 'prorated' => 'internet_income', 'otc' => 'connection_income', 'product' => 'sales_income',
        'rent' => 'rent_income', 'deposit' => 'deposits', 'previous_due' => 'opening_equity', 'other' => 'service_income'];

    /** স্টক মুভমেন্টের ধরন → উল্টো দিকের খাত (বাকি ধরনে মজুদের মোট দাম বদলায় না; কেনা আসে সাপ্লায়ারের লেজার থেকে) */
    private const STOCK = ['opening' => 'opening_equity', 'sale' => 'cogs', 'sale_cancel' => 'cogs', 'install' => 'material', 'customer_return' => 'material',
        'damage' => 'stock_loss', 'adjustment' => 'stock_loss'];

    private const STOCK_LABELS = ['opening' => 'শুরুর স্টক', 'sale' => 'বিক্রি হওয়া মালের দাম', 'sale_cancel' => 'বিক্রি বাতিল, মাল ফেরত', 'install' => 'কাস্টমারের লাইনে খরচ',
        'customer_return' => 'ডিভাইস ফেরত', 'damage' => 'নষ্ট মাল', 'adjustment' => 'স্টক মেলানো'];

    public function __construct(private Journal $journal, private MoneyRouter $router) {}

    /** @var list<Model>|null বড় ইমপোর্টে (demo:seed) জমিয়ে রাখা সারি; null = স্বাভাবিক নিয়ম */
    private static ?array $held = null;

    /** $work চলার সময় commit এর অপেক্ষা না করে postHeld() ডাকলে জার্নাল লেখা হয় (একসাথে সেভ, তাই অনেক দ্রুত) */
    public static function holding(callable $work): mixed
    {
        self::$held = [];
        try {
            return $work();
        } finally {
            self::$held = null;
        }
    }

    public function postHeld(): void
    {
        while (self::$held && $row = array_shift(self::$held)) {
            $this->post($row);
        }
    }

    /** AppServiceProvider থেকে একবার */
    public static function listen(): void
    {
        foreach (self::SOURCES as $model) {
            $model::saved(fn (Model $row) => self::$held !== null ? self::$held[] = $row : DB::afterCommit(function () use ($row) {
                try {
                    app(self::class)->post($row);
                } catch (Throwable $e) {
                    report($e);
                }
            }));
        }
    }

    /** একই সারি বারবার দিলেও একবারই লেখে */
    public function post(Model $row): void
    {
        match (true) {
            $row instanceof CustomerTransaction => $this->customer($row),
            $row instanceof ResellerTransaction => $this->reseller($row),
            $row instanceof VendorTransaction => $this->vendor($row),
            $row instanceof StockMovement => $this->stock($row),
            $row instanceof ProductSale => $this->sale($row->id),
            $row instanceof CustomerDevice => $this->device($row->id),
            $row instanceof HotspotVoucherSale => $this->hotspot($row->id),
            default => null,
        };
    }

    /**
     * যেগুলোর জার্নাল হয়নি সেগুলো ধরা (আগের সব লেনদেন একবারে, পরে মাঝে মাঝে)। কোথাও আটকালে সেখান থেকেই পরের বার শুরু।
     *
     * @return array{checked: int, failed: list<string>}
     */
    public function sync(bool $all = false): array
    {
        $result = ['checked' => 0, 'failed' => []];
        foreach (self::SOURCES as $key => $model) {
            $mark = $all ? 0 : (int) Setting::get('accounts_sync', $key, 0);
            $stuck = null;
            $last = $mark;
            // বাতিল বিক্রি ও ফেরত জামানত পুরোনো সারিতেই হয়, তাই সাম্প্রতিক বদলগুলোও দেখা
            $model::withoutGlobalScopes()->where(fn ($q) => $q->where('id', '>', $mark)
                ->when(in_array($key, ['sale', 'device'], true), fn ($w) => $w->orWhere('updated_at', '>', now()->subDays(3))))
                ->chunkById(500, function ($rows) use (&$result, &$stuck, &$last, $key) {
                    foreach ($rows as $row) {
                        $result['checked']++;
                        try {
                            $this->post($row);
                        } catch (Throwable $e) {
                            report($e);
                            $stuck ??= $row->id;
                            $result['failed'][] = "{$key} #{$row->id}: {$e->getMessage()}";
                        }
                        $last = max($last, $row->id);
                    }
                });
            Setting::withoutEvents(fn () => Setting::put('accounts_sync', $key, $stuck ? min($stuck - 1, $last) : $last));
        }

        return $result;
    }

    // ── কাস্টমার লেজার ───────────────────────────────────

    private function customer(CustomerTransaction $t): void
    {
        $source = "ct:{$t->id}";
        if ($this->journal->has($source)) {
            return;
        }
        $branch = Customer::withoutGlobalScopes()->whereKey($t->customer_id)->value('branch_id');
        $party = ['customer', $t->customer_id];
        $receivable = ['receivable', $t->debit - $t->credit, $party];
        $write = fn (string $type, $date, array $lines) => $this->journal->post($source, $type, $date, $t->note, [$receivable, ...$lines], $branch, $t->created_by);

        if ($t->ref_type === 'payment') {
            $payment = Payment::withoutGlobalScopes()->findOrFail($t->ref_id);
            if ($t->type === 'refund') { // পেমেন্ট বাতিল
                $original = CustomerTransaction::where('type', 'payment')->where('ref_type', 'payment')->where('ref_id', $payment->id)->firstOrFail();
                $this->customer($original);
                $this->journal->reverse($source, "ct:{$original->id}", $t->created_at, (string) $t->note, $t->created_by);

                return;
            }
            [$account, $who] = $this->paymentMoney($payment, $branch);
            $write('payment', $payment->paid_at, [[$account, $t->credit, $who]]);

            return;
        }
        if ($t->ref_type === 'voucher') { // কাস্টমারকে অগ্রিম ফেরত
            $voucher = Voucher::with('money')->findOrFail($t->ref_id);
            $write('refund', $voucher->date, [[$voucher->money->account_id, -$t->debit]]);

            return;
        }

        $invoice = Invoice::withoutGlobalScopes()->with('items')->findOrFail($t->ref_id);
        $lines = $invoice->items->map(fn ($i) => [self::INVOICE_ITEMS[$i->item_type] ?? 'service_income', -$i->amount, $i->item_type === 'deposit' ? $party : null])->all();
        $lines[] = ['discount', $invoice->discount];
        $lines[] = ['vat_payable', -$invoice->vat];
        if ($t->type === 'invoice') {
            $write('invoice', $t->created_at, $lines);

            return;
        }
        // adjustment: বিল বাতিল (বিলের শেষ সমন্বয়) অথবা মওকুফ
        $cancel = $invoice->status === 'cancelled' && ! CustomerTransaction::where('type', 'adjustment')->where('ref_type', 'invoice')
            ->where('ref_id', $invoice->id)->where('id', '>', $t->id)->exists();
        $cancel ? $write('reversal', $t->created_at, [...array_map(fn ($l) => [$l[0], -$l[1], $l[2] ?? null], $lines), ['discount', -$invoice->waived]])
            : $write('waiver', $t->created_at, [['discount', $t->credit]]);
    }

    /** @return array{0: int|string, 1: ?array} */
    private function paymentMoney(Payment $p, ?int $branch): array
    {
        return match (true) {
            $p->method === 'reseller_balance' => ['reseller_balance', ['reseller', ResellerTransaction::where('payment_id', $p->id)->value('reseller_id')
                ?? Customer::withoutGlobalScopes()->whereKey($p->customer_id)->value('reseller_id')]],
            $p->method === 'deposit' => ['deposits', ['customer', $p->customer_id]],
            $p->gateway_transaction_id !== null => [$this->router->forMethod("gw_{$p->method}", $branch)->account_id, null],
            default => $this->router->received($p->method, $p->collected_by, $branch, $p->money_account_id),
        };
    }

    // ── রিসেলার ──────────────────────────────────────────

    private function reseller(ResellerTransaction $t): void
    {
        // recharge ও refund এর টাকা কাস্টমারের পেমেন্টের এন্ট্রিতেই আছে
        if (in_array($t->type, ['recharge', 'refund'], true) || $this->journal->has("rt:{$t->id}")) {
            return;
        }
        $reseller = $t->reseller()->withoutGlobalScopes()->first();
        $amount = $t->credit - $t->debit; // + = রিসেলারের ব্যালেন্স বাড়ল
        $contra = match (true) {
            $t->type === 'commission' => 'reseller_commission',
            $t->type === 'topup' || $t->money_account_id !== null => $this->router->received($t->method ?? 'cash', $t->created_by, $reseller?->branch_id, $t->money_account_id),
            default => $amount > 0 ? 'other_expense' : 'other_income',
        };
        [$account, $who] = is_array($contra) ? $contra : [$contra, null];
        $labels = ['topup' => 'রিসেলারের টাকা জমা', 'commission' => 'রিসেলার কমিশন', 'adjustment' => 'রিসেলারের ব্যালেন্স ঠিক করা'];
        $this->journal->post("rt:{$t->id}", 'reseller', $t->created_at, ($labels[$t->type] ?? $t->type).' — '.$reseller?->name.($t->note ? " ({$t->note})" : ''),
            [['reseller_balance', -$amount, ['reseller', $t->reseller_id]], [$account, $amount, $who]], $reseller?->branch_id, $t->created_by);
    }

    // ── সাপ্লায়ার ─────────────────────────────────────────

    private function vendor(VendorTransaction $t): void
    {
        $source = "vt:{$t->id}";
        if ($this->journal->has($source)) {
            return;
        }
        $payable = ['payable', $t->debit - $t->credit, ['vendor', $t->vendor_id]];
        $note = trim("{$t->vendor?->name}: {$t->note}");
        if (in_array($t->type, ['payment_void', 'bill_cancel'], true)) {
            $original = VendorTransaction::where('type', $t->type === 'bill_cancel' ? 'bill' : 'payment')->where('ref_type', $t->ref_type)->where('ref_id', $t->ref_id)->firstOrFail();
            $this->vendor($original);
            $this->journal->reverse($source, "vt:{$original->id}", $t->date, $note, $t->created_by);

            return;
        }
        $branch = null;
        $contra = $t->credit - $t->debit;
        if ($t->type === 'purchase') {
            $account = 'inventory';
            $branch = PurchaseOrder::with(['warehouse' => fn ($q) => $q->withoutGlobalScopes()])->find($t->ref_id)?->warehouse?->branch_id;
        } elseif ($t->type === 'payment') {
            $payment = VendorPayment::findOrFail($t->ref_id);
            $money = $payment->money_account_id ? MoneyAccount::findOrFail($payment->money_account_id) : $this->router->forMethod($payment->method, $payment->creator?->branch_id);
            [$account, $branch] = [$money->account_id, $money->branch_id ?? $payment->creator?->branch_id];
        } elseif ($t->type === 'bill') {
            $account = VendorBill::findOrFail($t->ref_id)->account_id;
        } else {
            $account = $t->type === 'opening' ? 'opening_equity' : 'other_expense';
        }
        $this->journal->post($source, $t->type === 'opening' ? 'opening' : ($t->type === 'purchase' ? 'purchase' : 'vendor'), $t->date, $note, [$payable, [$account, $contra]], $branch, $t->created_by);
    }

    // ── স্টক ও বিক্রি ──────────────────────────────────────

    private function stock(StockMovement $m): void
    {
        $contra = self::STOCK[$m->type] ?? null;
        if (! $contra) {
            return;
        }
        // একসাথে করা কাজ (এক বিক্রির সব মাল, এক ইনস্টলেশন) এক এন্ট্রিতে
        [$source, $rows] = match (true) {
            $m->batch !== null => ["stb:{$m->batch}:{$m->type}", StockMovement::where('batch', $m->batch)->where('type', $m->type)],
            $m->ref_type !== null => ["str:{$m->ref_type}:{$m->ref_id}:{$m->type}", StockMovement::where('ref_type', $m->ref_type)->where('ref_id', $m->ref_id)->where('type', $m->type)],
            default => ["stm:{$m->id}", StockMovement::whereKey($m->id)],
        };
        if ($this->journal->has($source)) {
            return;
        }
        $value = round((float) $rows->get(['quantity', 'unit_cost'])->sum(fn ($r) => round($r->quantity * $r->unit_cost, 2)), 2); // + ঢুকল, − বের হলো
        $sale = $m->ref_type === 'product_sale' && $m->type === 'sale' ? ProductSale::find($m->ref_id) : null;
        $this->journal->post($source, 'stock', $sale?->date ?? $m->created_at, self::STOCK_LABELS[$m->type].($m->note ? ": {$m->note}" : ''),
            [['inventory', $value], [$contra, -$value]], Warehouse::withoutGlobalScopes()->whereKey($m->warehouse_id)->value('branch_id'), $m->created_by);
    }

    /** বিক্রির নগদ অংশ (বাকি অংশ কাস্টমারের বিলে আছে) */
    private function sale(int $id): void
    {
        $sale = ProductSale::find($id);
        if (! $sale || $sale->paid <= 0) {
            return;
        }
        $branch = Warehouse::withoutGlobalScopes()->whereKey($sale->warehouse_id)->value('branch_id');
        if (! $this->journal->has("ps:{$id}")) {
            [$account, $who] = $this->router->received($sale->method ?? 'cash', $sale->created_by, $branch, $sale->money_account_id);
            $this->journal->post("ps:{$id}", 'sale', $sale->date, "মাল বিক্রি {$sale->sale_no}", [[$account, $sale->paid, $who], ['sales_income', -$sale->paid]], $branch, $sale->created_by);
        }
        if ($sale->status === 'cancelled') {
            $this->journal->reverse("ps:{$id}:cancel", "ps:{$id}", $sale->cancelled_at ?? $sale->updated_at, "বিক্রি {$sale->sale_no} বাতিল: {$sale->cancel_reason}");
        }
    }

    /** Hotspot ভাউচার বিক্রি (অনলাইনেরটা গেটওয়ের হিসাবে) */
    private function hotspot(int $id): void
    {
        $sale = HotspotVoucherSale::find($id);
        if (! $sale || $sale->amount <= 0 || $this->journal->has("hv:{$id}")) {
            return;
        }
        [$account, $who] = $sale->gateway_transaction_id ? [$this->router->forMethod("gw_{$sale->method}", $sale->branch_id)->account_id, null]
            : $this->router->received($sale->method, $sale->created_by, $sale->branch_id, $sale->money_account_id);
        $this->journal->post("hv:{$id}", 'sale', $sale->date, "Hotspot ভাউচার বিক্রি {$sale->sale_no} ({$sale->quantity} টা)", [[$account, $sale->amount, $who], ['internet_income', -$sale->amount]], $sale->branch_id, $sale->created_by);
    }

    /** ডিভাইসের জামানত নেওয়া ও ফেরত (বিলে নিলে বিলের এন্ট্রিতে, বকেয়ায় সমন্বয় করলে পেমেন্টের এন্ট্রিতে) */
    private function device(int $id): void
    {
        $d = CustomerDevice::with('product:id,name')->find($id);
        if (! $d || $d->deposit <= 0) {
            return;
        }
        $customer = Customer::withoutGlobalScopes()->find($d->customer_id);
        $party = ['customer', $d->customer_id];
        $name = "{$d->product?->name} — {$customer?->code} {$customer?->name}";
        if ($d->deposit_source !== 'bill' && ! $this->journal->has("cd:{$id}:deposit")) {
            [$account, $who] = $d->deposit_source === 'cash' ? $this->router->received('cash', $d->installed_by, $customer?->branch_id) : ['opening_equity', null];
            $this->journal->post("cd:{$id}:deposit", 'deposit', $d->installed_at, "জামানত নেওয়া: {$name}",
                [[$account, $d->deposit, $who], ['deposits', -$d->deposit, $party]], $customer?->branch_id, $d->installed_by);
        }
        if ($d->deposit_refunded && $d->refund_to !== 'balance' && ! $this->journal->has("cd:{$id}:refund")) {
            $money = $d->refund_to === 'forfeit' ? 'other_income'
                : ($d->refund_account_id ? MoneyAccount::findOrFail($d->refund_account_id)->account_id : $this->router->forMethod('cash', $customer?->branch_id)->account_id);
            $this->journal->post("cd:{$id}:refund", 'deposit', $d->returned_at ?? $d->updated_at, ($d->refund_to === 'forfeit' ? 'জামানত কেটে রাখা: ' : 'জামানত ফেরত: ').$name,
                [['deposits', $d->deposit, $party], [$money, -$d->deposit]], $customer?->branch_id);
        }
    }
}
