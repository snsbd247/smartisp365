<?php

namespace App\Modules\Notification\Services;

use App\Modules\Core\Services\AuditLogger;
use App\Modules\Customer\Models\Customer;
use App\Modules\Notification\Jobs\SendSmsBatch;
use App\Modules\Notification\Models\NotificationLog;
use App\Modules\Notification\Models\SmsBatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** এক বার্তা অনেককে: বাল্ক SMS পেজ ও লাইনের সমস্যার নোটিশ এখান থেকে পাঠায় (queue দিয়ে) */
class BulkSms
{
    public const MAX_RECIPIENTS = 20000;

    /** @param Builder<Customer> $customers */
    public function toCustomers(Builder $customers, string $body, array $filters, int $userId): SmsBatch
    {
        if (($count = (clone $customers)->count()) > self::MAX_RECIPIENTS) {
            throw ValidationException::withMessages(['filter' => 'একবারে সর্বোচ্চ '.self::MAX_RECIPIENTS." জনকে পাঠানো যায় ({$count} জন হচ্ছে)"]);
        }
        $rows = [];
        $customers->with('services.package')->chunkById(500, function ($chunk) use (&$rows, $body) {
            foreach ($chunk as $customer) {
                if ($to = SmsService::normalize($customer->mobile)) {
                    $rows[] = ['to' => $to, 'body' => SmsService::fill($body, self::vars($customer)), 'customer_id' => $customer->id];
                }
            }
        });

        return $this->queue($rows, $body, $filters, $userId);
    }

    /** @param list<array{to: string, body: string, customer_id: ?int}> $rows */
    public function queue(array $rows, string $body, array $filters, int $userId): SmsBatch
    {
        if (! $rows) {
            throw ValidationException::withMessages(['filter' => 'কাউকে পাওয়া যায়নি (সঠিক মোবাইল নম্বরসহ)']);
        }
        $batch = DB::transaction(function () use ($rows, $body, $filters, $userId) {
            $batch = SmsBatch::create(['filters' => $filters, 'body' => $body, 'total' => count($rows), 'status' => 'queued', 'created_by' => $userId]);
            $now = now();
            foreach (array_chunk($rows, 500) as $chunk) {
                NotificationLog::insert(array_map(fn ($row) => $row + [
                    'channel' => 'sms', 'batch_id' => $batch->id, 'parts' => SmsService::parts($row['body']), 'status' => 'queued',
                    'created_by' => $userId, 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }
            SendSmsBatch::dispatch($batch->id);

            return $batch;
        });
        AuditLogger::log('sms_bulk_sent', null, [], ['batch_id' => $batch->id, 'total' => $batch->total, 'filters' => $batch->filters]);

        return $batch;
    }

    /** কাস্টমারভিত্তিক {চলক} */
    public static function vars(Customer $customer): array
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
}
