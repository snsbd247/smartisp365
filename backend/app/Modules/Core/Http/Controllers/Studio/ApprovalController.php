<?php

namespace App\Modules\Core\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\ApprovalService;
use App\Modules\Core\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Studio → অনুমোদন: যার সিদ্ধান্ত দেওয়ার অনুমতি আছে সে সব দেখে, বাকিরা শুধু নিজের অনুরোধ */
class ApprovalController extends Controller
{
    use ApiResponse;

    public function __construct(private ApprovalService $approvals) {}

    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.status' => ['nullable', Rule::in(ApprovalRequest::STATUSES)],
            'filter.type' => ['nullable', Rule::in(array_keys(ApprovalService::TYPES))],
            'filter.mine' => ['nullable', 'boolean'],
        ])['filter'] ?? [];
        $user = $request->user();

        $page = $this->visible($user)->with(['customer', 'requester', 'decider'])
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filter['mine'] ?? null, fn ($q) => $q->where('requested_by', $user->id))
            ->orderByRaw("status = 'pending' desc")->latest('id')
            ->paginate($this->perPage($request));

        return $this->ok(collect($page->items())->map(fn ($a) => $this->row($a, $user)), '', [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ]);
    }

    /** মেনুর ব্যাজ ও ড্যাশবোর্ডের জন্য: আমার সিদ্ধান্তের অপেক্ষায় কয়টা */
    public function count(Request $request): JsonResponse
    {
        $user = $request->user();
        $types = $this->approvals->decidableTypes($user);

        return $this->ok(['pending' => $types ? $this->visible($user)->whereIn('type', $types)->where('status', 'pending')
            ->where('requested_by', '!=', $user->id)->count() : 0]);
    }

    public function approve(Request $request, ApprovalRequest $approval): JsonResponse
    {
        $this->authorizeDecision($request, $approval);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
        $this->approvals->approve($approval, $request->user(), $note);

        return $this->ok(null, 'অনুমোদন হয়েছে');
    }

    public function reject(Request $request, ApprovalRequest $approval): JsonResponse
    {
        $this->authorizeDecision($request, $approval);
        $note = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'বাতিলের কারণ লিখুন'])['note'];
        $this->approvals->reject($approval, $request->user(), $note);

        return $this->ok(null, 'অনুরোধ বাতিল হয়েছে');
    }

    public function cancel(Request $request, ApprovalRequest $approval): JsonResponse
    {
        $this->approvals->cancel($approval, $request->user());

        return $this->ok(null, 'অনুরোধ ফিরিয়ে নেওয়া হয়েছে');
    }

    private function visible(User $user): Builder
    {
        $types = $this->approvals->decidableTypes($user);

        return ApprovalRequest::query()
            ->when($user->branch_id, fn ($q, $branch) => $q->where(fn ($w) => $w->where('branch_id', $branch)->orWhere('requested_by', $user->id)))
            ->where(fn ($q) => $q->whereIn('type', $types)->orWhere('requested_by', $user->id));
    }

    private function authorizeDecision(Request $request, ApprovalRequest $approval): void
    {
        abort_unless($this->approvals->canDecide($request->user(), $approval), 403);
    }

    private function row(ApprovalRequest $a, User $user): array
    {
        return $a->only(['id', 'type', 'status', 'amount', 'reason', 'payload', 'decision_note']) + [
            'customer' => $a->customer?->only(['id', 'code', 'name', 'mobile']),
            'requested_by' => $a->requester?->name,
            'decided_by' => $a->decider?->name,
            'decided_at' => $a->decided_at?->toIso8601String(),
            'created_at' => $a->created_at->toIso8601String(),
            'can_decide' => $a->status === 'pending' && $this->approvals->canDecide($user, $a),
            'can_cancel' => $a->status === 'pending' && $a->requested_by === $user->id,
        ];
    }
}
