<?php

namespace App\Modules\Customer\Services;

use App\Modules\Customer\Models\Customer;
use App\Modules\Package\Models\Package;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** কাস্টমার তালিকা, বকেয়া তালিকা ও Excel export এর একই ফিল্টার */
class CustomerQuery
{
    public const STATUSES = ['active', 'suspended', 'pending', 'free', 'left', 'hotspot'];

    private const SORTS = ['code', 'name', 'balance', 'created_at'];

    public function build(Request $request): Builder
    {
        $data = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.search' => ['nullable', 'string', 'max:100'],
            'filter.status' => ['nullable', Rule::in(self::STATUSES)],
            'filter.kyc_status' => ['nullable', 'in:pending,verified,rejected'],
            'filter.connection_type' => ['nullable', Rule::in(Package::TYPES)],
            'filter.branch_id' => ['nullable', 'integer'],
            'filter.zone_id' => ['nullable', 'integer'],
            'filter.area_id' => ['nullable', 'integer'],
            'filter.package_id' => ['nullable', 'integer'],
            'filter.reseller_id' => ['nullable', 'integer'],
            'filter.router_id' => ['nullable', 'integer'],
            'filter.online' => ['nullable', 'in:0,1'],
            'filter.due' => ['nullable', 'boolean'],
            'filter.ids' => ['nullable', 'array', 'max:500'], // তালিকা থেকে বাছা কাস্টমার
            'filter.ids.*' => ['integer'],
            'filter.expiring_days' => ['nullable', 'integer', 'between:0,60'],
            'sort' => ['nullable', 'string', 'max:30'],
        ]);
        $filter = $data['filter'] ?? [];
        $query = Customer::query();

        foreach (['status', 'kyc_status', 'branch_id', 'zone_id', 'reseller_id'] as $column) {
            $query->when($filter[$column] ?? null, fn ($q, $value) => $q->where($column, $value));
        }
        // শুধু WiFi কোড কেনা কাস্টমার মাসিক তালিকায় মেশে না; স্ট্যাটাস বাছলে, খুঁজলে বা আইডি দিলে আসে
        if (empty($filter['status']) && empty($filter['ids']) && empty($filter['due']) && trim($filter['search'] ?? '') === '') {
            $query->where('status', '!=', 'hotspot');
        }
        $query->when($filter['area_id'] ?? null, fn ($q, $id) => $q->whereIn('area_id', fn ($a) => $a->select('id')->from('areas')->where('id', $id)->orWhere('parent_id', $id)));
        $query->when($filter['ids'] ?? null, fn ($q, $ids) => $q->whereIn('id', $ids));
        $query->when($filter['due'] ?? null, fn ($q) => $q->where('balance', '>', 0));
        foreach (['package_id', 'connection_type', 'router_id'] as $column) {
            $query->when($filter[$column] ?? null, fn ($q, $value) => $q->whereHas('services', fn ($s) => $s->where($column, $value)));
        }
        if (isset($filter['online'])) { // অফলাইন = চালু থাকার কথা কিন্তু লাইনে নেই
            $query->whereHas('services', fn ($s) => $filter['online'] ? $s->where('is_online', true) : $s->where('status', 'active')->where('is_online', false));
        }
        if (isset($filter['expiring_days'])) {
            $query->whereHas('services', fn ($s) => $s->where('status', 'active')->whereBetween('expiry_at', [now(), now()->addDays((int) $filter['expiring_days'])->endOfDay()]));
        }
        $query->when(trim($filter['search'] ?? ''), $this->search(...));

        $sort = $data['sort'] ?? '-created_at';
        $column = ltrim($sort, '-');

        return $query->orderBy(in_array($column, self::SORTS, true) ? $column : 'created_at', $sort[0] === '-' ? 'desc' : 'asc')->orderByDesc('id');
    }

    private function search(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $query->where(function ($w) use ($search, $like) {
            $w->where('code', 'like', $like)->orWhere('name', 'like', $like)
                ->orWhere('mobile', 'like', $like)->orWhere('alt_mobile', 'like', $like)
                ->orWhereHas('services', fn ($s) => $s->where('username', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)->orWhere('mac_address', 'like', $like));
            if (preg_match('/^(\d{10}|\d{13}|\d{17})$/', $search)) {
                $w->orWhere('nid_hash', Customer::nidHash($search));
            }
        });
    }
}
