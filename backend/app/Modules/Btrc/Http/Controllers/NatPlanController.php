<?php

namespace App\Modules\Btrc\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Btrc\Models\NatPlan;
use App\Modules\Btrc\Services\NatScript;
use App\Modules\Btrc\Support\Ip;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Studio → BTRC লগ → NAT Port Block */
class NatPlanController extends Controller
{
    use ApiResponse;

    public function index(): JsonResponse
    {
        return $this->ok(NatPlan::with('router:id,name')->orderByRaw('active_to IS NOT NULL')->orderByDesc('id')->get()->map(fn (NatPlan $p) => $this->row($p)));
    }

    public function store(Request $request): JsonResponse
    {
        $plan = NatPlan::create($this->validated($request));

        return $this->ok($this->row($plan), 'যোগ হয়েছে। এখন স্ক্রিপ্ট রাউটারে চালিয়ে "চালু হয়েছে" চাপুন।', [], 201);
    }

    public function update(Request $request, NatPlan $plan): JsonResponse
    {
        if ($plan->active_from) {
            return $this->fail('চালু ব্লক বদলালে পুরোনো সময়ের হিসাব ভুল হয়ে যাবে। এটা বন্ধ করে নতুন একটা বানান।', 409);
        }
        $plan->update($this->validated($request));

        return $this->ok($this->row($plan), 'আপডেট হয়েছে');
    }

    /** রাউটারে স্ক্রিপ্ট চালানোর পর; এই সময় থেকে খোঁজার সময় ব্যবহার হয় */
    public function activate(NatPlan $plan): JsonResponse
    {
        if ($plan->active_from) {
            return $this->fail('আগেই চালু হয়েছে', 409);
        }
        foreach (NatPlan::activeAt(now())->get() as $other) {
            foreach (['public', 'private'] as $side) {
                $same = $side === 'public' || $other->router_id === $plan->router_id;
                if ($same && Ip::toInt($plan["{$side}_from"]) <= Ip::toInt($other["{$side}_to"]) && Ip::toInt($plan["{$side}_to"]) >= Ip::toInt($other["{$side}_from"])) {
                    return $this->fail("\"{$other->name}\" এ একই IP চালু আছে। আগে সেটা বন্ধ করুন।", 409);
                }
            }
        }
        $plan->update(['active_from' => now()]);

        return $this->ok($this->row($plan), 'চালু হয়েছে');
    }

    public function stop(NatPlan $plan): JsonResponse
    {
        if (! $plan->active_from || $plan->active_to) {
            return $this->fail('এটা চালু নেই', 409);
        }
        $plan->update(['active_to' => now()]);

        return $this->ok($this->row($plan), 'বন্ধ হয়েছে। পুরোনো সময়ের হিসাব থেকে যাবে। রাউটার থেকে নিয়মগুলো সরানোর স্ক্রিপ্ট চালান।');
    }

    public function destroy(NatPlan $plan): JsonResponse
    {
        if ($plan->active_from) {
            return $this->fail('যেটা চালু ছিল সেটা মোছা যায় না, পুরোনো লগ খুঁজতে লাগে', 409);
        }
        $plan->delete();

        return $this->ok(null, 'মুছে ফেলা হয়েছে');
    }

    public function script(Request $request, NatPlan $plan): Response
    {
        $remove = $request->boolean('remove');

        return response($remove ? NatScript::remove($plan) : NatScript::add($plan), 200, ['Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"sisp-nat{$plan->id}".($remove ? '-remove' : '').'.rsc"']);
    }

    /** কার কোন Public IP ও পোর্ট */
    public function blocks(Request $request, NatPlan $plan): JsonResponse
    {
        $count = min($plan->users(), $plan->capacity());
        $size = 100;
        $page = max(1, $request->integer('page', 1));
        $only = $request->query('ip');
        $blocks = $only && filter_var($only, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            ? array_filter([$plan->blockOf($only)])
            : array_map($plan->block(...), range(min(($page - 1) * $size, $count - 1), min($page * $size, $count) - 1));
        $services = CustomerService::withoutGlobalScopes()->whereNull('deleted_at')->with(['customer' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'code', 'name')])
            ->where(fn ($q) => $q->whereIn('ip_address', array_column($blocks, 'private'))->orWhereIn('last_ip', array_column($blocks, 'private')))->get(['id', 'customer_id', 'ip_address', 'last_ip', 'is_online']);

        return $this->ok(array_values(array_map(function ($b) use ($services) {
            $s = $services->firstWhere('ip_address', $b['private']) ?? $services->where('is_online', true)->firstWhere('last_ip', $b['private']);

            return $b + ['customer' => $s?->customer?->only(['id', 'code', 'name'])];
        }, $blocks)), '', ['total' => $only ? count($blocks) : $count, 'per_page' => $size, 'current_page' => $page]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'router_id' => ['required', 'integer', Rule::exists('routers', 'id')->whereNull('deleted_at')], 'out_interface' => ['nullable', 'string', 'max:60'],
            'private_from' => ['required', 'ipv4'], 'private_to' => ['required', 'ipv4'], 'public_from' => ['required', 'ipv4'], 'public_to' => ['required', 'ipv4'],
            'port_from' => ['required', 'integer', 'between:1024,65000'], 'port_to' => ['required', 'integer', 'between:1100,65535', 'gt:port_from'], 'ports_per_user' => ['required', 'integer', 'between:64,64512'],
        ], ['*.ipv4' => 'সঠিক IPv4 ঠিকানা দিন', 'port_to.gt' => 'শেষ পোর্ট শুরুর চেয়ে বড় হতে হবে']);
        foreach (['private', 'public'] as $side) {
            if (Ip::toInt($data["{$side}_from"]) > Ip::toInt($data["{$side}_to"])) {
                throw ValidationException::withMessages(["{$side}_to" => 'শেষ IP শুরুর চেয়ে বড় হতে হবে']);
            }
        }
        $plan = new NatPlan($data);
        if ($plan->users() > 4096) {
            throw ValidationException::withMessages(['private_to' => 'একটায় সর্বোচ্চ ৪০৯৬ জন; বেশি হলে ভাগ করে বানান']);
        }
        if ($plan->capacity() < $plan->users()) {
            throw ValidationException::withMessages(['ports_per_user' => "এতে {$plan->capacity()} জনের জায়গা হয়, কিন্তু IP আছে {$plan->users()} টা। পোর্ট কমান বা Public IP বাড়ান।"]);
        }

        return $data;
    }

    private function row(NatPlan $p): array
    {
        return $p->only(['id', 'router_id', 'name', 'private_from', 'private_to', 'public_from', 'public_to', 'port_from', 'port_to', 'ports_per_user', 'out_interface']) + [
            'router' => $p->router?->name, 'users' => $p->users(), 'capacity' => $p->capacity(), 'per_ip' => $p->perIp(),
            'status' => $p->active_to ? 'stopped' : ($p->active_from ? 'active' : 'draft'), 'active_from' => $p->active_from?->toIso8601String(), 'active_to' => $p->active_to?->toIso8601String()];
    }
}
