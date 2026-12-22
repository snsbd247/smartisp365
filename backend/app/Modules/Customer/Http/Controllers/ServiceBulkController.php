<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Package\Models\Package;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * একসাথে অনেক কানেকশনে কাজ — এলাকা/জোন/প্যাকেজ/রিসেলার ধরে।
 * preview = শুধু কয়টা কানেকশন পড়বে তা জানায়, কিছু বদলায় না।
 */
class ServiceBulkController extends Controller
{
    use ApiResponse;

    private const MAX_DAYS = 15;

    public function __construct(private BillingService $billing) {}

    /** নেটওয়ার্ক বন্ধ থাকার ক্ষতিপূরণ: চালু কানেকশনের মেয়াদ N দিন বাড়ে (BillingService::shiftExpiry) */
    public function extend(Request $request): JsonResponse
    {
        $data = $request->validate([
            'days' => ['required', 'integer', 'between:1,'.self::MAX_DAYS],
            'reason' => ['required', 'string', 'max:200'],
            'preview' => ['sometimes', 'boolean'],
        ]);
        $query = $this->query($request, ['free', 'left'])->where('status', 'active')->whereNotNull('expiry_at');
        if ($request->boolean('preview')) {
            return $this->ok(['count' => $query->count()]);
        }

        set_time_limit(900);
        $done = 0;
        $query->select(['id', 'customer_id'])->chunkById(200, function ($services) use (&$done, $data) {
            foreach ($services as $service) {
                $done += (int) $this->billing->shiftExpiry($service, (int) $data['days'], $data['reason']);
            }
        });
        AuditLogger::log('services_bulk_extended', null, [], ['count' => $done, 'days' => (int) $data['days'], 'reason' => $data['reason'], 'filter' => $request->input('filter')]);

        return $this->ok(['count' => $done], "{$done}টি কানেকশনের মেয়াদ {$data['days']} দিন বাড়ানো হয়েছে");
    }

    /** এক প্যাকেজের সব (বা বাছাই করা এলাকার) কানেকশন অন্য প্যাকেজে; পরের বিল থেকে নতুন দাম */
    public function package(Request $request): JsonResponse
    {
        $data = $request->validate([
            'filter.package_id' => ['required', 'integer', 'exists:packages,id'],
            'to_package_id' => ['required', 'integer', 'different:filter.package_id',
                Rule::exists('packages', 'id')->where('status', 'active')->whereNull('deleted_at')],
            'reason' => ['required', 'string', 'max:200'],
            'preview' => ['sometimes', 'boolean'],
        ], ['filter.package_id.required' => 'কোন প্যাকেজ থেকে বদলাবেন তা বাছুন']);
        $from = Package::withTrashed()->findOrFail($data['filter']['package_id']);
        $to = Package::findOrFail($data['to_package_id']);
        if ($from->connection_type !== $to->connection_type) {
            return $this->fail('একই ধরনের কানেকশনের প্যাকেজে বদলানো যায়', 422, ['to_package_id' => ['একই ধরনের কানেকশনের প্যাকেজ বাছুন']]);
        }
        $query = $this->query($request, ['left'])->where('status', '!=', 'disabled');
        if ($request->boolean('preview')) {
            return $this->ok(['count' => $query->count()]);
        }

        set_time_limit(900);
        $done = 0;
        // chunkById: আগের অংশ বদলে গেলেও পরের অংশ id দিয়ে খোঁজে, তাই কেউ বাদ পড়ে না
        $query->chunkById(200, function ($services) use (&$done, $to, $data) {
            foreach ($services as $service) {
                $old = $service->package_id;
                $service->forceFill(['package_id' => $to->id])->saveQuietly();
                AuditLogger::log('package_changed', $service, ['package_id' => $old], ['package_id' => $to->id, 'reason' => $data['reason']]);
                $done++;
            }
        });
        AuditLogger::log('services_bulk_package', null, [], ['count' => $done, 'from' => $from->name, 'to' => $to->name, 'reason' => $data['reason'], 'filter' => $request->input('filter')]);

        return $this->ok(['count' => $done], "{$done}টি কানেকশন {$to->name} প্যাকেজে নেওয়া হয়েছে");
    }

    /** @param  list<string>  $skip  এই স্ট্যাটাসের কাস্টমার বাদ */
    private function query(Request $request, array $skip): Builder
    {
        $filter = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.branch_id' => ['nullable', 'integer'],
            'filter.zone_id' => ['nullable', 'integer'],
            'filter.area_id' => ['nullable', 'integer'],
            'filter.package_id' => ['nullable', 'integer'],
            'filter.reseller_id' => ['nullable', 'integer'],
            'filter.connection_type' => ['nullable', Rule::in(Package::TYPES)],
        ])['filter'] ?? [];

        return CustomerService::query()
            ->when($filter['package_id'] ?? null, fn ($q, $v) => $q->where('package_id', $v))
            ->when($filter['connection_type'] ?? null, fn ($q, $v) => $q->where('connection_type', $v))
            ->whereHas('customer', function ($c) use ($filter, $skip) {
                $c->whereNotIn('status', $skip);
                foreach (['branch_id', 'zone_id', 'reseller_id'] as $column) {
                    $c->when($filter[$column] ?? null, fn ($q, $v) => $q->where($column, $v));
                }
                $c->when($filter['area_id'] ?? null, fn ($q, $id) => $q->whereIn('area_id', fn ($a) => $a->select('id')->from('areas')->where('id', $id)->orWhere('parent_id', $id)));
            });
    }
}
