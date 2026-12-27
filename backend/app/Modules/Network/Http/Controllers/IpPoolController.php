<?php

namespace App\Modules\Network\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\CustomerService;
use App\Modules\Network\Models\IpPool;
use App\Modules\Network\Models\Router;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Studio → নেটওয়ার্ক → IP Pool: কোন ব্লকে কয়টা IP হাতে দেওয়া, পরের খালিটা কোনটা */
class IpPoolController extends Controller
{
    use ApiResponse;

    public function index(): JsonResponse
    {
        $used = $this->used();

        return $this->ok($this->visible()->with('router:id,name')->orderBy('type')->orderBy('name')->get()->map(function (IpPool $p) use ($used) {
            [$first, $last] = self::range($p->cidr);
            $inside = array_filter($used, fn ($ip) => $ip >= $first && $ip <= $last);

            return $p->only(['id', 'router_id', 'name', 'cidr', 'type', 'gateway', 'notes']) + ['router' => $p->router?->name,
                'size' => max(1, $last - $first - 1), 'used' => count($inside), 'next_free' => self::free($p, $first, $last, array_flip($inside))];
        }));
    }

    public function store(Request $request): JsonResponse
    {
        $pool = IpPool::create($this->validated($request));

        return $this->ok(['id' => $pool->id], 'IP Pool যোগ হয়েছে', [], 201);
    }

    public function update(Request $request, IpPool $pool): JsonResponse
    {
        $this->visible()->findOrFail($pool->id);
        $pool->update($this->validated($request));

        return $this->ok(null, 'IP Pool আপডেট হয়েছে');
    }

    public function destroy(IpPool $pool): JsonResponse
    {
        $this->visible()->findOrFail($pool->id);
        $pool->delete();

        return $this->ok(null, 'IP Pool মুছে ফেলা হয়েছে');
    }

    /** ব্লকের ভেতরে কাকে কোন IP দেওয়া */
    public function addresses(Request $request, IpPool $pool): JsonResponse
    {
        $this->visible()->findOrFail($pool->id);
        [$first, $last] = self::range($pool->cidr);
        $rows = CustomerService::with('customer:id,code,name')->whereNotNull('ip_address')->get(['id', 'customer_id', 'ip_address', 'mac_address', 'connection_type', 'status', 'is_online'])
            ->filter(fn ($s) => ($ip = ip2long($s->ip_address)) !== false && $ip >= $first && $ip <= $last)->sortBy(fn ($s) => ip2long($s->ip_address))->values();

        return $this->ok($rows->map(fn ($s) => $s->only(['id', 'ip_address', 'mac_address', 'connection_type', 'status', 'is_online']) + ['customer' => $s->customer?->only(['id', 'code', 'name'])]));
    }

    /** রাউটার ছাড়া ও নিজের ব্রাঞ্চের রাউটারের Pool */
    private function visible(): Builder
    {
        return IpPool::query()->where(fn ($q) => $q->whereNull('router_id')->orWhereIn('router_id', Router::select('id')));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'cidr' => ['required', 'string', 'max:50', 'regex:#^\d{1,3}(\.\d{1,3}){3}/\d{1,2}$#'], 'type' => ['required', Rule::in(IpPool::TYPES)],
            'router_id' => ['nullable', 'integer', Rule::exists('routers', 'id')->whereNull('deleted_at')], 'gateway' => ['nullable', 'ipv4'], 'notes' => ['nullable', 'string', 'max:300'],
        ], ['cidr.regex' => 'এভাবে লিখুন: 10.10.0.0/24']);
        if (! empty($data['router_id']) && ! Router::whereKey($data['router_id'])->exists()) {
            throw ValidationException::withMessages(['router_id' => 'রাউটার পাওয়া যায়নি']);
        }
        [$ip, $bits] = explode('/', $data['cidr']);
        if (ip2long($ip) === false || $bits < 8 || $bits > 32) {
            throw ValidationException::withMessages(['cidr' => 'সঠিক IP ব্লক দিন (/8 থেকে /32)']);
        }
        [$first, $last] = self::range($data['cidr']);
        $data['cidr'] = long2ip($first)."/{$bits}"; // 10.10.0.5/24 → 10.10.0.0/24
        if (! empty($data['gateway']) && (ip2long($data['gateway']) < $first || ip2long($data['gateway']) > $last)) {
            throw ValidationException::withMessages(['gateway' => 'Gateway এই ব্লকের ভেতরে নয়']);
        }

        return $data;
    }

    /** @return array{0: int, 1: int} প্রথম ও শেষ IP */
    private static function range(string $cidr): array
    {
        [$ip, $bits] = explode('/', $cidr);
        $size = 1 << (32 - (int) $bits);
        $first = intdiv(ip2long($ip), $size) * $size;

        return [$first, $first + $size - 1];
    }

    /** @return list<int> সব ব্রাঞ্চ মিলিয়ে, না হলে অন্যের IP খালি দেখাত */
    private function used(): array
    {
        return CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->whereNotNull('ip_address')->pluck('ip_address')->map(fn ($ip) => ip2long($ip))->filter()->values()->all();
    }

    private static function free(IpPool $pool, int $first, int $last, array $used): ?string
    {
        if (in_array($pool->type, ['nat', 'pppoe'], true)) {
            return null; // এগুলো রাউটার নিজে দেয়
        }
        $gateway = $pool->gateway ? ip2long($pool->gateway) : null;
        [$from, $to] = $last - $first > 2 ? [$first + 1, $last - 1] : [$first, $last]; // network ও broadcast বাদ
        for ($ip = $from; $ip <= $to; $ip++) {
            if ($ip !== $gateway && ! isset($used[$ip])) {
                return long2ip($ip);
            }
        }

        return null;
    }
}
