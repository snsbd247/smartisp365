<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerQuery;
use App\Modules\Notification\Jobs\SendSmsBatch;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Models\SmsBatch;
use App\Modules\Notification\Services\CustomerNotifier;
use App\Modules\Notification\Services\SmsService;
use App\Modules\Notification\Services\SmsSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Studio → SMS: একক/বাল্ক পাঠানো, লগ, বাল্কের তালিকা */
class SmsController extends Controller
{
    use ApiResponse;

    private const MAX_NUMBERS = 100;

    private const MAX_RECIPIENTS = 20000;

    public function __construct(private SmsService $sms, private CustomerQuery $query) {}

    /** কতজন পাবে, কয় ভাগ, একটা নমুনা */
    public function preview(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $body = $data['body'];
        if ($data['mode'] === 'numbers') {
            $numbers = $this->numbers($data['numbers'] ?? '');
            $parts = SmsService::parts(SmsService::fill($body, []));

            return $this->ok(['count' => count($numbers), 'parts' => $parts, 'total_parts' => $parts * count($numbers), 'sample' => SmsService::fill($body, []), 'live' => SmsSettings::live()]);
        }
        if ($data['mode'] === 'customer') {
            $customer = Customer::with('services.package')->findOrFail($data['customer_id']);
            $sample = SmsService::fill($body, $this->vars($customer));

            return $this->ok(['count' => SmsService::normalize($customer->mobile) ? 1 : 0, 'parts' => SmsService::parts($sample),
                'total_parts' => SmsService::parts($sample), 'sample' => $sample, 'live' => SmsSettings::live()]);
        }
        $query = $this->recipients($data);
        $count = (clone $query)->count();
        $first = (clone $query)->with('services.package')->first();
        $sample = $first ? SmsService::fill($body, $this->vars($first)) : SmsService::fill($body, []);
        $parts = SmsService::parts($sample);

        return $this->ok(['count' => $count, 'parts' => $parts, 'total_parts' => $parts * $count, 'sample' => $sample, 'live' => SmsSettings::live()]);
    }

    public function send(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $user = $request->user();

        if ($data['mode'] === 'customer') {
            $customer = Customer::with('services.package')->findOrFail($data['customer_id']);
            $log = $this->sms->send((string) $customer->mobile, SmsService::fill($data['body'], $this->vars($customer)), ['customer_id' => $customer->id]);
            if (! $log) {
                return $this->fail('কাস্টমারের মোবাইল নম্বর সঠিক নয়', 422, ['body' => ['কাস্টমারের মোবাইল নম্বর সঠিক নয়']]);
            }
            AuditLogger::log('sms_sent', $customer, [], ['to' => $log->to]);

            return $this->ok(['batch_id' => null, 'count' => 1], 'SMS পাঠানোর জন্য জমা হয়েছে');
        }

        $batch = DB::transaction(function () use ($data, $user) {
            if ($data['mode'] === 'numbers') {
                $numbers = $this->numbers($data['numbers'] ?? '');
                $rows = array_map(fn ($n) => ['to' => $n, 'body' => SmsService::fill($data['body'], []), 'customer_id' => null], $numbers);
                $filters = ['numbers' => count($numbers)];
            } else {
                $query = $this->recipients($data);
                if (($count = (clone $query)->count()) > self::MAX_RECIPIENTS) {
                    throw ValidationException::withMessages(['filter' => 'একবারে সর্বোচ্চ '.self::MAX_RECIPIENTS." জনকে পাঠানো যায় ({$count} জন হচ্ছে)"]);
                }
                $rows = [];
                $query->with('services.package')->chunkById(500, function ($customers) use (&$rows, $data) {
                    foreach ($customers as $customer) {
                        if ($to = SmsService::normalize($customer->mobile)) {
                            $rows[] = ['to' => $to, 'body' => SmsService::fill($data['body'], $this->vars($customer)), 'customer_id' => $customer->id];
                        }
                    }
                });
                $filters = array_filter($data['filter'] ?? [], fn ($v) => $v !== null && $v !== '');
            }
            if (! $rows) {
                throw ValidationException::withMessages(['filter' => 'কাউকে পাওয়া যায়নি (সঠিক মোবাইল নম্বরসহ)']);
            }
            $batch = SmsBatch::create(['filters' => $filters, 'body' => $data['body'], 'total' => count($rows), 'status' => 'queued', 'created_by' => $user->id]);
            $now = now();
            foreach (array_chunk($rows, 500) as $chunk) {
                NotificationLog::insert(array_map(fn ($row) => $row + [
                    'channel' => 'sms', 'batch_id' => $batch->id, 'parts' => SmsService::parts($row['body']), 'status' => 'queued',
                    'created_by' => $user->id, 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }
            SendSmsBatch::dispatch($batch->id);

            return $batch;
        });
        AuditLogger::log('sms_bulk_sent', null, [], ['batch_id' => $batch->id, 'total' => $batch->total, 'filters' => $batch->filters]);

        return $this->ok(['batch_id' => $batch->id, 'count' => $batch->total], "{$batch->total} জনের SMS পাঠানোর জন্য জমা হয়েছে");
    }

    public function logs(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter.status' => ['nullable', Rule::in(NotificationLog::STATUSES)],
            'filter.template_key' => ['nullable', 'string', 'max:40'],
            'filter.batch_id' => ['nullable', 'integer'],
            'filter.customer_id' => ['nullable', 'integer'],
            'filter.search' => ['nullable', 'string', 'max:50'],
            'filter.from' => ['nullable', 'date'],
            'filter.to' => ['nullable', 'date'],
        ])['filter'] ?? [];
        $page = NotificationLog::visible()->with(['customer:id,code,name', 'creator:id,name'])
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['template_key'] ?? null, fn ($q, $v) => $v === 'manual' ? $q->whereNull('template_key') : $q->where('template_key', $v))
            ->when($f['batch_id'] ?? null, fn ($q, $v) => $q->where('batch_id', $v))
            ->when($f['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($f['search'] ?? null, function ($q, $v) {
                $digits = preg_replace('/\D/', '', $v);
                $q->where(fn ($w) => $w->where('body', 'like', '%'.addcslashes($v, '%_\\').'%')
                    ->when(strlen($digits) >= 4, fn ($x) => $x->orWhere('to', 'like', "%{$digits}%")));
            })
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', date('Y-m-d', strtotime($v.' +1 day'))))
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (NotificationLog $log) => [
            'id' => $log->id, 'to' => $log->to, 'body' => $log->body, 'parts' => $log->parts, 'status' => $log->status,
            'template_key' => $log->template_key, 'provider' => $log->provider, 'error' => $log->error, 'batch_id' => $log->batch_id,
            'customer' => $log->customer ? $log->customer->only(['id', 'code', 'name']) : null,
            'by' => $log->creator?->name, 'created_at' => $log->created_at?->toIso8601String(), 'sent_at' => $log->sent_at?->toIso8601String(),
        ]), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function summary(): JsonResponse
    {
        $count = fn ($from) => NotificationLog::visible()->where('created_at', '>=', $from)->selectRaw('status, COUNT(*) n, SUM(parts) parts')
            ->groupBy('status')->get()->mapWithKeys(fn ($r) => [$r->status => ['count' => (int) $r->n, 'parts' => (int) $r->parts]]);

        return $this->ok([
            'today' => $count(today()), 'month' => $count(now()->startOfMonth()),
            'live' => SmsSettings::live(), 'driver' => SmsSettings::get('driver'),
        ]);
    }

    public function batches(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = SmsBatch::with('creator:id,name')
            ->when($user->branch_id !== null || $user->locationScope(), fn ($q) => $q->where('created_by', $user->id))
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (SmsBatch $b) => [
            'id' => $b->id, 'body' => $b->body, 'filters' => $b->filters, 'total' => $b->total, 'sent' => $b->sent, 'failed' => $b->failed,
            'status' => $b->status, 'by' => $b->creator?->name, 'created_at' => $b->created_at?->toIso8601String(),
            'finished_at' => $b->finished_at?->toIso8601String(),
        ]), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function cancel(Request $request, SmsBatch $batch): JsonResponse
    {
        abort_unless($batch->created_by === $request->user()->id || $request->user()->branch_id === null, 403);
        if (in_array($batch->status, ['done', 'cancelled'], true)) {
            return $this->fail('এই বাল্ক আগেই শেষ বা বাতিল', 409);
        }
        DB::transaction(function () use ($batch) {
            $batch->update(['status' => 'cancelled', 'finished_at' => now()]);
            $left = $batch->logs()->where('status', 'queued')->update(['status' => 'failed', 'error' => 'বাতিল করা হয়েছে']);
            $batch->increment('failed', $left);
        });
        AuditLogger::log('sms_bulk_cancelled', null, [], ['batch_id' => $batch->id]);

        return $this->ok(null, 'বাকি SMS বাতিল হয়েছে');
    }

    /** কাস্টমারভিত্তিক {চলক} */
    private function vars(Customer $customer): array
    {
        $services = $customer->services->whereIn('status', ['active', 'suspended']);
        $expiry = $services->max('expiry_at');

        return [
            'name' => $customer->name, 'code' => $customer->code,
            'due' => CustomerNotifier::money(max(0, (float) $customer->balance)),
            'expiry' => $expiry ? $expiry->format('d-m-Y') : '—',
            'package' => $services->map(fn ($s) => $s->package?->name)->filter()->unique()->implode(', ') ?: '—',
        ];
    }

    private function recipients(array $data): Builder
    {
        $filter = array_filter($data['filter'] ?? [], fn ($v) => $v !== null && $v !== '');
        $query = $this->query->build(Request::create('/', 'GET', ['filter' => $filter]))->whereNotNull('mobile');
        if (($filter['status'] ?? null) !== 'left') {
            $query->where('status', '!=', 'left'); // ছেড়ে যাওয়াদের শুধু চাইলে
        }

        return $query->reorder()->orderBy('id');
    }

    /** কমা, স্পেস বা নতুন লাইনে আলাদা নম্বর → সঠিকগুলো (একবার করে) */
    private function numbers(string $text): array
    {
        $numbers = [];
        foreach (preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) as $raw) {
            $number = SmsService::normalize($raw) ?? throw ValidationException::withMessages(['numbers' => "সঠিক নম্বর নয়: {$raw}"]);
            $numbers[$number] = $number;
        }
        if (! $numbers || count($numbers) > self::MAX_NUMBERS) {
            throw ValidationException::withMessages(['numbers' => 'কমপক্ষে ১টা, সর্বোচ্চ '.self::MAX_NUMBERS.'টা নম্বর দিন']);
        }

        return array_values($numbers);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'mode' => ['required', 'in:customers,numbers,customer'],
            'body' => ['required', 'string', 'max:1000'],
            'numbers' => ['required_if:mode,numbers', 'nullable', 'string', 'max:3000'],
            'customer_id' => ['required_if:mode,customer', 'nullable', 'integer'],
            'filter' => ['nullable', 'array'],
        ], ['body.required' => 'বার্তা লিখুন', 'numbers.required_if' => 'নম্বর দিন']);
    }
}
