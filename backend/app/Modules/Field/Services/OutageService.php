<?php

namespace App\Modules\Field\Services;

use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Customer\Models\Customer;
use App\Modules\Field\Models\Outage;
use App\Modules\Network\Models\Router;
use App\Modules\Notification\Services\BulkSms;
use App\Modules\Olt\Models\NetworkDevice;
use App\Modules\Olt\Models\Onu;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** লাইনের সমস্যা/নির্ধারিত কাজের নোটিশ: কারা আক্রান্ত বের করা, পোর্টালে দেখানো, একসাথে SMS, ঠিক হলে জানানো */
final class OutageService
{
    public function __construct(private BulkSms $sms) {}

    /**
     * কারা আক্রান্ত (ছেড়ে যাওয়ারা বাদ); ইউজারের নিজের সীমার ভেতরে।
     *
     * @param  array{id?: int, port?: string, customer_ids?: int[]}  $scope
     * @return array{0: Builder<Customer>, 1: string} query ও জায়গার নাম
     */
    public function affected(string $type, array $scope): array
    {
        $id = (int) ($scope['id'] ?? 0);
        $services = fn ($where) => fn (Builder $q) => $q->whereHas('services', fn ($s) => $s->whereIn('status', ['active', 'suspended'])->where($where));
        $onus = fn (int $device, ?string $port) => $services(fn ($s) => $s->whereIn('customer_services.id', Onu::present()->select('customer_service_id')
            ->whereNotNull('customer_service_id')->where('network_device_id', $device)->when($port, fn ($q) => $q->where('port', $port))));
        $missing = fn () => throw ValidationException::withMessages(['scope' => 'কোথায় সমস্যা তা বাছুন']);

        [$label, $where] = match ($type) {
            'branch' => [($m = Branch::find($id) ?? $missing())->name, fn ($q) => $q->where('branch_id', $m->id)],
            'zone' => [($m = Zone::find($id) ?? $missing())->name, fn ($q) => $q->where('zone_id', $m->id)],
            'area' => [($m = Area::find($id) ?? $missing())->name, fn ($q) => $q->whereIn('area_id', [$m->id, ...Area::where('parent_id', $m->id)->pluck('id')])],
            'router' => [($m = Router::find($id) ?? $missing())->name, $services(fn ($s) => $s->where('router_id', $m->id))],
            'device' => [($m = NetworkDevice::where('type', 'olt')->find($id) ?? $missing())->name, $onus($m->id, null)],
            'pon' => [($m = NetworkDevice::where('type', 'olt')->find($id) ?? $missing())->name.' '.($port = ($scope['port'] ?? '') ?: $missing()), $onus($m->id, $port)],
            'map' => [mb_substr((string) ($scope['label'] ?? 'ম্যাপ থেকে বাছা'), 0, 200), fn ($q) => $q->whereIn('id', $scope['customer_ids'] ?? [])],
        };

        return [Customer::query()->whereNotIn('status', Customer::NOT_MONTHLY)->where(fn (Builder $q) => $where($q))->orderBy('id'), $label];
    }

    public function open(array $data, User $by): Outage
    {
        [$query, $label] = $this->affected($data['scope_type'], $data['scope'] ?? []);
        $ids = $query->pluck('id');
        if ($ids->isEmpty()) {
            throw ValidationException::withMessages(['scope' => 'এখানে কোনো কাস্টমার পাওয়া যায়নি']);
        }
        $outage = DB::transaction(function () use ($data, $by, $label, $ids) {
            $scope = array_intersect_key($data['scope'] ?? [], array_flip(['id', 'port', 'node_id']));
            $outage = Outage::create(['branch_id' => $by->branch_id, 'kind' => $data['kind'], 'title' => $data['title'], 'message' => $data['message'] ?? null,
                'scope_type' => $data['scope_type'], 'scope' => $scope, 'scope_label' => $label, 'starts_at' => Carbon::parse($data['starts_at'] ?? now()),
                'expected_at' => $data['expected_at'] ?? null, 'affected' => $ids->count(), 'created_by' => $by->id]);
            foreach ($ids->chunk(1000) as $chunk) {
                DB::table('outage_customers')->insert($chunk->map(fn ($id) => ['outage_id' => $outage->id, 'customer_id' => $id])->values()->all());
            }

            return $outage;
        });
        AuditLogger::log('outage_opened', $outage, [], ['title' => $outage->title, 'place' => $label, 'customers' => $outage->affected]);
        $this->sms($outage, $data['sms'] ?? null, $by);

        return $outage;
    }

    public function resolve(Outage $outage, ?string $resolution, ?string $sms, User $by): void
    {
        if ($outage->resolved_at) {
            throw new ConflictHttpException('এটি আগেই ঠিক হয়েছে বলে লেখা আছে');
        }
        $outage->update(['resolved_at' => now(), 'resolution' => trim((string) $resolution) ?: null, 'resolved_by' => $by->id]);
        AuditLogger::log('outage_resolved', $outage, [], ['title' => $outage->title]);
        $this->sms($outage, $sms, $by);
    }

    private function sms(Outage $outage, ?string $body, User $by): void
    {
        if (trim((string) $body) === '') {
            return;
        }
        abort_unless($by->can('sms.send'), 403, 'SMS পাঠানোর অনুমতি নেই');
        // নম্বর ছাড়া কাস্টমার থাকলে বা কারোই নম্বর না থাকলেও নোটিশ থেকে যায়
        $customers = Customer::whereIn('id', DB::table('outage_customers')->select('customer_id')->where('outage_id', $outage->id))->whereNotNull('mobile')->orderBy('id');
        if ((clone $customers)->exists()) {
            $this->sms->toCustomers($customers, $body, ['outage_id' => $outage->id, 'place' => $outage->scope_label], $by->id);
        }
    }

    /** পোর্টালের জন্য: এই কাস্টমারের চলমান সমস্যা বা সামনের নির্ধারিত কাজ */
    public static function forCustomer(int $customerId): array
    {
        return Outage::open()->whereIn('id', DB::table('outage_customers')->select('outage_id')->where('customer_id', $customerId))->latest('id')->limit(5)->get()
            ->map(fn (Outage $o) => $o->only(['id', 'kind', 'title', 'message']) + [
                'starts_at' => $o->starts_at->toIso8601String(), 'expected_at' => $o->expected_at?->toIso8601String(),
            ])->all();
    }
}
