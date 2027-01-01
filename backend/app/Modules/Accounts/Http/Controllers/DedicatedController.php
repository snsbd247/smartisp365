<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\DedicatedClient;
use App\Modules\Accounts\Models\DedicatedInvoice;
use App\Modules\Accounts\Models\DedicatedInvoiceItem;
use App\Modules\Accounts\Models\DedicatedLink;
use App\Modules\Accounts\Models\DedicatedPayment;
use App\Modules\Accounts\Models\JournalLine;
use App\Modules\Accounts\Services\DedicatedBilling;
use App\Modules\Accounts\Services\Journal;
use App\Modules\Accounts\Services\MoneyRouter;
use App\Modules\Accounts\Services\MushakView;
use App\Modules\Accounts\Support\AccountSettings;
use App\Modules\Accounts\Support\Mushak;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Studio → অ্যাকাউন্টস → ডেডিকেটেড ক্লায়েন্ট: লিংক, মাসিক বিল, পেমেন্ট, মূসক-৬.৩ */
class DedicatedController extends Controller
{
    use ApiResponse;

    public const METHODS = ['cash', 'bank', 'bkash', 'nagad'];

    public function __construct(private DedicatedBilling $billing) {}

    // ── ক্লায়েন্ট ────────────────────────────────

    public function clients(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.status' => ['nullable', 'in:active,closed'], 'filter.search' => ['nullable', 'string', 'max:100']])['filter'] ?? [];
        $clients = $this->visible($request)->with(['links', 'branch:id,name'])->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('mobile', 'like', "%{$v}%")->orWhere('bin', 'like', "%{$v}%")))
            ->orderBy('status')->orderBy('name')->get();
        $overdue = DedicatedInvoice::whereIn('dedicated_client_id', $clients->pluck('id'))->whereIn('status', DedicatedInvoice::OPEN)->whereDate('due_date', '<', today())
            ->groupBy('dedicated_client_id')->selectRaw('dedicated_client_id, SUM(due) AS due')->pluck('due', 'dedicated_client_id');

        return $this->ok($clients->map(fn (DedicatedClient $c) => $this->client($c) + ['overdue' => round((float) ($overdue[$c->id] ?? 0), 2)]), '',
            ['monthly' => round($clients->where('status', 'active')->sum(fn ($c) => $this->client($c)['monthly']), 2), 'balance' => round($clients->sum('balance'), 2), 'overdue' => round((float) $overdue->sum(), 2)]);
    }

    public function show(Request $request, int $client): JsonResponse
    {
        $client = $this->visible($request)->with(['links', 'branch:id,name'])->findOrFail($client);
        $billed = DedicatedInvoiceItem::whereIn('dedicated_link_id', $client->links->pluck('id'))->distinct()->pluck('dedicated_link_id')->flip();

        return $this->ok($this->client($client) + [
            'links' => $client->links->map(fn (DedicatedLink $l) => $this->link($l) + ['billed' => isset($billed[$l->id])]),
            'invoices' => $client->invoices()->with('items')->latest('issue_date')->latest('id')->limit(60)->get()->map(fn (DedicatedInvoice $i) => $this->invoiceRow($i)),
            'payments' => $client->payments()->with(['money:id,name', 'creator:id,name'])->latest('date')->latest('id')->limit(60)->get()->map(fn (DedicatedPayment $p) => $p->only(['id', 'receipt_no', 'amount', 'ait', 'method', 'reference', 'note', 'status', 'void_reason'])
                + ['date' => $p->date->toDateString(), 'money' => $p->money?->name, 'by' => $p->creator?->name]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->clientData($request) + ['branch_id' => $request->user()->branch_id];
        $links = $request->validate(['links' => ['nullable', 'array', 'max:20']] + $this->linkRules('links.*.'))['links'] ?? [];
        $opening = round((float) ($request->validate(['opening_due' => ['nullable', 'numeric', 'min:0', 'max:999999999']])['opening_due'] ?? 0), 2);
        $client = DB::transaction(function () use ($data, $links, $opening) {
            $client = DedicatedClient::create($data);
            $client->links()->createMany($links);
            if ($opening > 0) {
                $this->billing->create($client, [['description' => 'আগের বকেয়া', 'amount' => $opening]], today(), today(), 0, null, 'opening');
            }

            return $client;
        });

        return $this->ok(['id' => $client->id], 'ক্লায়েন্ট যোগ হয়েছে', [], 201);
    }

    public function update(Request $request, int $client): JsonResponse
    {
        $client = $this->visible($request)->findOrFail($client);
        $client->update($this->clientData($request) + ($request->user()->branch_id ? ['branch_id' => $request->user()->branch_id] : []));

        return $this->ok($this->client($client->load('links')), 'ক্লায়েন্ট আপডেট হয়েছে');
    }

    public function statement(Request $request, int $client): JsonResponse
    {
        $client = $this->visible($request)->findOrFail($client);
        $p = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $lines = fn () => JournalLine::where('party_type', 'dedicated')->where('party_id', $client->id)->where('account_id', app(Journal::class)->id('dedicated_receivable'));
        $running = $opening = round((float) $lines()->where('date', '<', $p['from'])->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) AS b')->value('b'), 2);
        $rows = $lines()->with('entry:id,narration,type')->where('date', '>=', $p['from'])->where('date', '<=', $p['to'])->orderBy('date')->orderBy('id')->get()->map(function (JournalLine $l) use (&$running) {
            $running = round($running + $l->debit - $l->credit, 2);

            return ['id' => $l->id, 'date' => $l->date->toDateString(), 'type' => $l->entry->type, 'note' => $l->entry->narration, 'debit' => $l->debit, 'credit' => $l->credit, 'balance' => $running];
        });

        return $this->ok(['client' => $this->client($client->load('links')), 'opening' => $opening, 'closing' => $running, 'debit' => round($rows->sum('debit'), 2), 'credit' => round($rows->sum('credit'), 2), 'rows' => $rows] + $p);
    }

    // ── লিংক ────────────────────────────────

    public function storeLink(Request $request, int $client): JsonResponse
    {
        $link = $this->visible($request)->findOrFail($client)->links()->create($request->validate($this->linkRules()));

        return $this->ok($this->link($link), 'লিংক যোগ হয়েছে', [], 201);
    }

    public function updateLink(Request $request, int $client, int $link): JsonResponse
    {
        $link = $this->visible($request)->findOrFail($client)->links()->findOrFail($link);
        $link->update($request->validate($this->linkRules()));

        return $this->ok($this->link($link), 'লিংক আপডেট হয়েছে');
    }

    public function destroyLink(Request $request, int $client, int $link): JsonResponse
    {
        $link = $this->visible($request)->findOrFail($client)->links()->findOrFail($link);
        if (DedicatedInvoiceItem::where('dedicated_link_id', $link->id)->exists()) {
            return $this->fail('এই লিংকের বিল হয়েছে, তাই মোছা যায় না। শেষের তারিখ দিয়ে বন্ধ করুন।', 409);
        }
        $link->delete();

        return $this->ok(null, 'লিংক মুছে ফেলা হয়েছে');
    }

    // ── বিল ────────────────────────────────

    /** বিল তৈরির আগে: এই মাসে কার কত, কারটা হয়ে গেছে */
    public function preview(Request $request): JsonResponse
    {
        $month = $this->month($request);

        return $this->ok($this->visible($request)->with('links')->where('status', 'active')->orderBy('name')->get()->map(fn (DedicatedClient $c) => ['id' => $c->id, 'name' => $c->name,
            'done' => $this->billing->hasMonth($c, $month), 'vat_rate' => $c->vat_rate, 'vat_included' => $c->vat_included,
            'items' => array_map(fn ($i) => collect($i)->only(['description', 'mbps', 'rate', 'days', 'amount'])->all(), $this->billing->monthItems($c, $month))])
            ->filter(fn ($r) => $r['items'])->map(fn ($r) => $r + ['amount' => round(array_sum(array_column($r['items'], 'amount')), 2)])->values());
    }

    public function generate(Request $request): JsonResponse
    {
        $month = $this->month($request);
        $ids = $request->validate(['client_ids' => ['required', 'array', 'min:1'], 'client_ids.*' => ['integer']])['client_ids'];
        $made = 0;
        foreach ($this->visible($request)->with('links')->where('status', 'active')->whereIn('id', $ids)->get() as $client) {
            $made += $this->billing->monthly($client, $month, 'month') ? 1 : 0;
        }

        return $this->ok(['created' => $made], $made ? "{$made}টা বিল তৈরি হয়েছে" : 'নতুন কোনো বিল হয়নি (আগেই হয়ে গেছে)');
    }

    /** মাসিক ছাড়া অন্য বিল (সংযোগ ফি, ডিভাইস ইত্যাদি) */
    public function storeInvoice(Request $request, int $client): JsonResponse
    {
        $client = $this->visible($request)->findOrFail($client);
        $data = $request->validate(['items' => ['required', 'array', 'min:1', 'max:20'], 'items.*.description' => ['required', 'string', 'max:200'], 'items.*.amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'note' => ['nullable', 'string', 'max:500']]);
        $invoice = $this->billing->create($client, array_map(fn ($i) => ['description' => $i['description'], 'amount' => (float) $i['amount']], $data['items']), today(), today(), (float) ($data['discount'] ?? 0), $data['note'] ?? null, 'manual');

        return $this->ok($this->invoiceRow($invoice->load('items')), "বিল {$invoice->number} তৈরি হয়েছে", [], 201);
    }

    /** বিল বা চালান ছাপার তথ্য */
    public function invoice(Request $request, int $invoice): JsonResponse
    {
        return $this->ok($this->printable($this->findInvoice($request, $invoice)));
    }

    public function cancelInvoice(Request $request, int $invoice): JsonResponse
    {
        $this->billing->cancelInvoice($this->findInvoice($request, $invoice), $request->validate(['reason' => ['required', 'string', 'max:300']])['reason']);

        return $this->ok(null, 'বিল বাতিল হয়েছে');
    }

    /** মূসক-৬.৩ ছাপার তথ্য (সাধারণ বিলের সাথে একই ছক) */
    public function challanView(Request $request, int $invoice, MushakView $view): JsonResponse
    {
        if (! Mushak::enabled()) {
            return $this->fail(Mushak::NEEDS_BIN, 409);
        }

        return $this->ok($view->challan($this->findInvoice($request, $invoice)));
    }

    public function challan(Request $request, int $invoice, MushakView $view): JsonResponse
    {
        if (! Mushak::enabled()) {
            return $this->fail(Mushak::NEEDS_BIN, 409);
        }

        return $this->ok($view->challan($this->billing->challan($this->findInvoice($request, $invoice))->load(['client', 'items'])), 'চালান তৈরি হয়েছে');
    }

    // ── পেমেন্ট ────────────────────────────────

    public function pay(Request $request, int $client): JsonResponse
    {
        $client = $this->visible($request)->findOrFail($client);
        $locked = AccountSettings::get('locked_until');
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'], 'ait' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($locked ? ["after:{$locked}"] : [])], 'method' => ['required', Rule::in(self::METHODS)], 'money_account_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:500']], ['date.after' => 'এই তারিখ পর্যন্ত হিসাব বন্ধ করা আছে']);
        MoneyRouter::check($data['money_account_id'] ?? null, $request->user());
        $payment = $this->billing->pay($client, $data);

        return $this->ok(['id' => $payment->id, 'receipt_no' => $payment->receipt_no, 'balance' => $client->refresh()->balance], "পেমেন্ট নেওয়া হয়েছে, রসিদ {$payment->receipt_no}", [], 201);
    }

    public function voidPayment(Request $request, int $payment): JsonResponse
    {
        $payment = DedicatedPayment::whereIn('dedicated_client_id', $this->visible($request)->select('id'))->findOrFail($payment);
        $this->billing->voidPayment($payment, $request->validate(['reason' => ['required', 'string', 'max:300']])['reason']);

        return $this->ok(null, 'পেমেন্ট বাতিল হয়েছে');
    }

    // ────────────────────────────────

    private function client(DedicatedClient $c): array
    {
        $today = today();

        return $c->only(['id', 'name', 'contact_person', 'mobile', 'email', 'address', 'bin', 'branch_id', 'vat_rate', 'vat_included', 'ait_rate', 'due_days', 'status', 'balance', 'note']) + [
            'branch' => $c->relationLoaded('branch') ? $c->branch?->name : null,
            'monthly' => round($c->links->filter(fn ($l) => $l->start_date->lte($today) && (! $l->end_date || $l->end_date->gte($today)))->sum(fn ($l) => $l->monthly()), 2),
            'mbps' => round((float) $c->links->filter(fn ($l) => $l->start_date->lte($today) && (! $l->end_date || $l->end_date->gte($today)))->sum('mbps'), 2), 'link_count' => $c->links->count(),
        ];
    }

    private function link(DedicatedLink $l): array
    {
        return $l->only(['id', 'name', 'mbps', 'rate', 'note']) + ['start_date' => $l->start_date->toDateString(), 'end_date' => $l->end_date?->toDateString(), 'monthly' => $l->monthly()];
    }

    private function invoiceRow(DedicatedInvoice $i): array
    {
        return $i->only(['id', 'number', 'subtotal', 'discount', 'vat_rate', 'vat', 'total', 'paid', 'due', 'status', 'challan_no', 'note', 'cancel_reason', 'generated_by']) + [
            'period_start' => $i->period_start->toDateString(), 'period_end' => $i->period_end->toDateString(), 'issue_date' => $i->issue_date->toDateString(), 'due_date' => $i->due_date->toDateString(),
            'challan_at' => $i->challan_at?->toIso8601String(), 'items' => $i->items->map(fn (DedicatedInvoiceItem $item) => $item->only(['id', 'description', 'mbps', 'rate', 'days', 'amount'])),
        ];
    }

    private function printable(DedicatedInvoice $i): array
    {
        $company = Setting::group('company');

        return $this->invoiceRow($i) + ['client' => $i->client->only(['id', 'name', 'contact_person', 'mobile', 'address', 'bin', 'balance']),
            'seller' => ['name' => $company['name'] ?? null, 'address' => $company['address'] ?? null, 'bin' => $company['bin'] ?? null],
            'signatory' => AccountSettings::get('vat_signatory'), 'signatory_title' => AccountSettings::get('vat_signatory_title')];
    }

    private function findInvoice(Request $request, int $id): DedicatedInvoice
    {
        return DedicatedInvoice::with(['client', 'items'])->whereIn('dedicated_client_id', $this->visible($request)->select('id'))->findOrFail($id);
    }

    private function month(Request $request): Carbon
    {
        $month = Carbon::createFromFormat('!Y-m', $request->validate(['month' => ['required', 'date_format:Y-m']])['month']);
        abort_if($month->gt(today()), 422, 'সামনের মাসের বিল এখন করা যায় না');

        return $month;
    }

    private function visible(Request $request)
    {
        return DedicatedClient::query()->when($request->user()->branch_id, fn ($q, $b) => $q->where('branch_id', $b));
    }

    private function clientData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'], 'contact_person' => ['nullable', 'string', 'max:100'], 'mobile' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'], 'bin' => ['nullable', 'string', 'max:30'], 'vat_rate' => ['required', 'numeric', 'between:0,50'], 'vat_included' => ['required', 'boolean'],
            'ait_rate' => ['required', 'numeric', 'between:0,50'], 'due_days' => ['required', 'integer', 'between:0,180'], 'status' => ['sometimes', 'in:active,closed'], 'note' => ['nullable', 'string', 'max:500'],
        ] + ($request->user()->branch_id ? [] : ['branch_id' => ['nullable', 'integer', 'exists:branches,id']]));
    }

    private function linkRules(string $prefix = ''): array
    {
        return [$prefix.'name' => ['required', 'string', 'max:150'], $prefix.'mbps' => ['nullable', 'numeric', 'gt:0', 'max:9999999'], $prefix.'rate' => ['required', 'numeric', 'min:0', 'max:99999999'],
            $prefix.'start_date' => ['required', 'date_format:Y-m-d'], $prefix.'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$prefix.'start_date'], $prefix.'note' => ['nullable', 'string', 'max:255']];
    }
}
