<?php

namespace App\Modules\Core\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Core\Http\Resources\AuditLogResource;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** অডিট লগ — শুধু দেখা যায়, বদলানো বা মোছার কোনো API নেই */
class AuditLogController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.user_id' => ['nullable', 'integer'],
            'filter.action' => ['nullable', 'string', 'max:50'],
            'filter.type' => ['nullable', Rule::in(array_keys(AuditLog::TYPES))],
            'filter.ip' => ['nullable', 'string', 'max:45'],
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d'],
        ])['filter'] ?? [];

        $logs = $this->visible($request)
            ->with(['user', 'auditable' => fn (MorphTo $q) => $q->withoutGlobalScope(SoftDeletingScope::class)])
            ->when($filter['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filter['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($filter['type'] ?? null, fn ($q, $v) => $q->where('auditable_type', AuditLog::TYPES[$v]))
            ->when($filter['ip'] ?? null, fn ($q, $v) => $q->where('ip', $v))
            ->when($filter['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($filter['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', Carbon::parse($v)->endOfDay()))
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->paginated($logs, AuditLogResource::class);
    }

    /** ফিল্টারের ড্রপডাউন */
    public function options(Request $request): JsonResponse
    {
        $own = $request->user()->branch_id;

        return $this->ok([
            'actions' => $this->visible($request)->distinct()->orderBy('action')->pluck('action'),
            'types' => array_keys(AuditLog::TYPES),
            'users' => User::withTrashed()->when($own, fn ($q) => $q->where('branch_id', $own))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** ব্রাঞ্চ-নির্দিষ্ট ইউজার শুধু নিজের ব্রাঞ্চের ইউজারদের কাজ দেখবে */
    private function visible(Request $request): Builder
    {
        $own = $request->user()->branch_id;

        return AuditLog::query()->when($own, fn ($q) => $q->whereIn('user_id', User::withTrashed()->where('branch_id', $own)->select('id')));
    }
}
