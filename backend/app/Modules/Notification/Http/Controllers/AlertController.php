<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Notification\Http\Resources\AlertResource;
use App\Modules\Notification\Models\Alert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.status' => ['nullable', 'in:open,acknowledged,resolved'],
            'filter.severity' => ['nullable', 'in:warning,critical'],
        ])['filter'] ?? [];

        $alerts = Alert::with('acknowledger')
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['severity'] ?? null, fn ($q, $v) => $q->where('severity', $v))
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->paginated($alerts, AlertResource::class);
    }

    /** হেডারের বেল ও ড্যাশবোর্ড: এখনো ঠিক হয়নি এমন অ্যালার্ট */
    public function active(Request $request): JsonResponse
    {
        $alerts = Alert::active()->with('acknowledger')
            ->orderByRaw("CASE severity WHEN 'critical' THEN 0 ELSE 1 END")->latest('opened_at')->limit(20)->get();

        return $this->ok([
            'open_count' => Alert::where('status', 'open')->count(),
            'items' => AlertResource::collection($alerts)->resolve($request),
        ]);
    }

    /** "দেখেছি": বেলের সংখ্যা থেকে বাদ যায়, আর মনে করিয়ে দেওয়ার বার্তা বন্ধ হয়; ঠিক হলে নিজে থেকেই resolved */
    public function acknowledge(Request $request, Alert $alert): JsonResponse
    {
        if ($alert->status !== 'open') {
            return $this->fail('এই অ্যালার্ট আর খোলা নেই', 409);
        }
        $alert->update(['status' => 'acknowledged', 'acknowledged_by' => $request->user()->id, 'acknowledged_at' => now()]);
        AuditLogger::log('alert_acknowledged', $alert, [], ['name' => mb_substr($alert->message, 0, 200)]);

        return $this->ok(null, 'দেখা হয়েছে বলে চিহ্নিত');
    }
}
