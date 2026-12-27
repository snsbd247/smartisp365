<?php

namespace App\Modules\Payment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Payment\Models\MfsDevice;
use App\Modules\Payment\Models\MfsMessage;
use App\Modules\Payment\Services\MfsInbox;
use App\Modules\Payment\Services\OnlinePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Studio → বিলিং → পার্সোনাল bKash/Nagad ইনবক্স: SMS গুলো, অনুমোদন/বাতিল, SMS টেস্টার, ফোন (ডিভাইস) */
class MfsController extends Controller
{
    use ApiResponse;

    public function __construct(private MfsInbox $inbox) {}

    public function messages(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter.status' => ['nullable', Rule::in([...MfsMessage::STATUSES, 'open', 'all'])],
            'filter.wallet' => ['nullable', Rule::in(array_keys(MfsInbox::WALLETS))],
            'filter.device_id' => ['nullable', 'integer'],
            'filter.search' => ['nullable', 'string', 'max:50'],
            'filter.from' => ['nullable', 'date'],
            'filter.to' => ['nullable', 'date'],
        ])['filter'] ?? [];
        $status = $f['status'] ?? 'open';
        $page = MfsMessage::visible()->with(['customer:id,code,name,mobile,balance', 'payment:id,receipt_no', 'handler:id,name', 'device:id,name'])
            ->when($status === 'open', fn ($q) => $q->whereIn('status', MfsMessage::OPEN))
            ->when(! in_array($status, ['open', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($f['wallet'] ?? null, fn ($q, $v) => $q->where('wallet', $v))
            ->when($f['device_id'] ?? null, fn ($q, $v) => $q->where('mfs_device_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('received_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('received_at', '<=', $v))
            ->when(trim($f['search'] ?? ''), fn ($q, $v) => $q->where(fn ($q) => $q->where('trx_id', 'like', "%{$v}%")->orWhere('from_number', 'like', "%{$v}%")
                ->orWhere('reference', 'like', "%{$v}%")->orWhereHas('customer', fn ($c) => $c->where('code', $v)->orWhere('name', 'like', "%{$v}%"))))
            ->latest('received_at')->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (MfsMessage $m) => self::row($m))->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function summary(): JsonResponse
    {
        $open = MfsMessage::visible()->whereIn('status', MfsMessage::OPEN);
        $approved = MfsMessage::visible()->where('status', 'approved')->where('handled_at', '>=', today());

        return $this->ok([
            'new' => (clone $open)->where('status', 'new')->count(),
            'matched' => (clone $open)->where('status', 'matched')->count(),
            'approved_today' => ['count' => (clone $approved)->count(), 'amount' => (float) (clone $approved)->sum('amount')],
            'devices' => MfsDevice::orderBy('id')->get(['id', 'name', 'number', 'last_seen_at', 'is_active']),
        ]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['customer_id' => ['required', 'integer']], ['customer_id.required' => 'কাস্টমার বাছুন']);
        $message = MfsMessage::visible()->findOrFail($id);
        $customer = Customer::findOrFail($data['customer_id']); // নিজের সীমার কাস্টমারই শুধু
        $message = $this->inbox->approve($message, $customer, $request->user());

        return $this->ok(self::row($message->load(['customer:id,code,name,mobile,balance', 'payment:id,receipt_no', 'handler:id,name', 'device:id,name'])),
            "৳{$message->amount} {$customer->name} এর হিসাবে জমা হয়েছে");
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'কেন বাতিল লিখুন']);
        $message = $this->inbox->reject(MfsMessage::visible()->findOrFail($id), $data['note'], $request->user());

        return $this->ok(self::row($message->load(['customer:id,code,name,mobile,balance', 'payment:id,receipt_no', 'handler:id,name', 'device:id,name'])), 'বাতিল করা হয়েছে');
    }

    /** SMS টেস্টার: লেখা দিলে কী বোঝা গেল আর কোন কাস্টমারে মিলবে (কিছু জমা হয় না) */
    public function parse(Request $request): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:2000'], 'sender' => ['nullable', 'string', 'max:50']], ['text.required' => 'SMS এর লেখা দিন']);
        $parsed = MfsInbox::parse($data['text'], $data['sender'] ?? null);
        if (! $parsed) {
            return $this->ok(['parsed' => null], 'এটা টাকা আসার SMS বলে বোঝা যায়নি');
        }
        [$customer, $by] = MfsInbox::match($parsed['reference'], $parsed['from_number']);

        return $this->ok([
            'parsed' => $parsed,
            'trusted' => MfsInbox::trustedSender($data['sender'] ?? null, $parsed['wallet']),
            'customer' => $customer?->only(['id', 'code', 'name', 'mobile']),
            'match_by' => $by,
            'duplicate' => $parsed['wallet'] !== null && (MfsMessage::where('wallet', $parsed['wallet'])->where('trx_id', $parsed['trx_id'])->exists()
                || Payment::withoutGlobalScopes()->where('method', $parsed['wallet'])->where('reference', $parsed['trx_id'])->where('status', 'verified')->exists()),
        ]);
    }

    // ── ফোন (ডিভাইস) ─────────────────────────────────────

    public function devices(Request $request): JsonResponse
    {
        return $this->ok([
            'devices' => MfsDevice::orderBy('id')->get()->map(fn (MfsDevice $d) => self::device($d))->all(),
            'url' => OnlinePaymentService::safeBase($request->query('base'), $request).'/api/v1/mfs/inbox',
        ]);
    }

    public function storeDevice(Request $request): JsonResponse
    {
        abort_unless($request->user()->seesWholeCompany(), 403); // এই টোকেন দিয়ে সব ব্রাঞ্চের কাস্টমারের টাকা জমা হয়
        $data = $this->validateDevice($request);
        $device = new MfsDevice($data + ['created_by' => $request->user()->id]);
        $token = $device->issueToken();
        $device->save();

        return $this->ok(['device' => self::device($device), 'token' => $token], 'ফোন যোগ হয়েছে — টোকেনটা এখনই অ্যাপে বসান, পরে আর দেখা যাবে না', status: 201);
    }

    public function updateDevice(Request $request, MfsDevice $device): JsonResponse
    {
        abort_unless($request->user()->seesWholeCompany(), 403);
        $device->update($this->validateDevice($request) + $request->validate(['is_active' => ['sometimes', 'boolean']]));

        return $this->ok(self::device($device), 'সংরক্ষণ হয়েছে');
    }

    /** টোকেন হারালে বা ফোন বদলালে নতুন টোকেন — আগেরটা আর চলবে না */
    public function tokenDevice(Request $request, MfsDevice $device): JsonResponse
    {
        abort_unless($request->user()->seesWholeCompany(), 403);
        $token = $device->issueToken();
        $device->save();

        return $this->ok(['device' => self::device($device), 'token' => $token], 'নতুন টোকেন তৈরি হয়েছে, আগেরটা আর চলবে না');
    }

    public function destroyDevice(Request $request, MfsDevice $device): JsonResponse
    {
        abort_unless($request->user()->seesWholeCompany(), 403);
        $device->delete(); // আসা SMS গুলো থেকে যায়

        return $this->ok(null, 'ফোন মুছে ফেলা হয়েছে');
    }

    private function validateDevice(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'number' => ['nullable', 'string', 'max:20'],
        ], ['name.required' => 'ফোনের একটা নাম দিন']);
    }

    private static function device(MfsDevice $d): array
    {
        return [
            'id' => $d->id, 'name' => $d->name, 'number' => $d->number, 'token_hint' => $d->token_hint, 'is_active' => $d->is_active,
            'last_seen_at' => $d->last_seen_at?->toIso8601String(), 'created_at' => $d->created_at?->toIso8601String(),
        ];
    }

    public static function row(MfsMessage $m): array
    {
        return [
            'id' => $m->id, 'wallet' => $m->wallet, 'sender' => $m->sender, 'kind' => $m->kind, 'amount' => $m->amount,
            'trx_id' => $m->trx_id, 'from_number' => $m->from_number, 'reference' => $m->reference, 'status' => $m->status,
            'match_by' => $m->match_by, 'note' => $m->note, 'raw_text' => $m->raw_text,
            'received_at' => $m->received_at?->toIso8601String(), 'handled_at' => $m->handled_at?->toIso8601String(),
            'customer' => $m->customer ? $m->customer->only(['id', 'code', 'name', 'mobile']) + ['due' => max(0.0, (float) $m->customer->balance)] : null,
            'payment' => $m->payment ? $m->payment->only(['id', 'receipt_no']) : null,
            'handler' => $m->handler?->name,
            'device' => $m->device?->name,
        ];
    }
}
