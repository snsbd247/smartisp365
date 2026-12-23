<?php

namespace App\Modules\Core\Services;

use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Notification\Services\Notify;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * অনুমোদন ব্যবস্থা (architecture.md §৭ ঝ): কেউ অনুরোধ করে, অনুমতিপ্রাপ্ত অন্য কেউ অনুমোদন বা বাতিল করে।
 * অনুমোদন হলে তখনই কাজটা হয় (handler); কাজ না হলে (যেমন বিল এর মধ্যে পরিশোধ হয়ে গেছে) অনুরোধ অপেক্ষাতেই থাকে।
 * নতুন ধরন: TYPES এ অনুমতি ও handler যোগ করুন।
 */
class ApprovalService
{
    /** type => [কে সিদ্ধান্ত দিতে পারে, অনুমোদন হলে কী চলবে, বাতিল বা ফিরিয়ে নিলে কী চলবে (থাকলে)] */
    public const TYPES = [
        'bill_waiver' => ['permission' => 'billing.approve', 'handler' => [BillingService::class, 'approveWaiver']],
        'voucher' => ['permission' => 'accounts.approve', 'handler' => [VoucherService::class, 'approveRequest'], 'closed' => [VoucherService::class, 'closeRequest']],
    ];

    public function request(string $type, float $amount, string $reason, array $payload, ?Model $ref = null, ?Customer $customer = null, ?int $branchId = null): ApprovalRequest
    {
        $approval = ApprovalRequest::create([
            'type' => $type, 'ref_type' => $ref ? strtolower(class_basename($ref)) : null, 'ref_id' => $ref?->getKey(),
            'customer_id' => $customer?->id, 'branch_id' => $customer?->branch_id ?? $branchId, 'amount' => round($amount, 2),
            'payload' => $payload, 'reason' => $reason, 'status' => 'pending', 'requested_by' => auth('web')->id(),
        ]);
        AuditLogger::log('approval_requested', $approval, [], ['type' => $type, 'amount' => $approval->amount, 'reason' => $reason]);
        Notify::users($this->deciders($approval), 'approval_requested', self::LABELS[$type].' — অনুমোদনের অনুরোধ (৳'.$approval->amount.')',
            $reason, '/studio/billing/approvals');

        return $approval;
    }

    /** নোটিফিকেশনের লেখায় ধরনের নাম */
    private const LABELS = ['bill_waiver' => 'বিল মওকুফ', 'voucher' => 'খরচ/জার্নাল'];

    /** যারা এই অনুরোধে সিদ্ধান্ত দিতে পারেন (সুপার এডমিনসহ) */
    private function deciders(ApprovalRequest $approval)
    {
        $permission = self::TYPES[$approval->type]['permission'];

        return User::query()->where(fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', 'super_admin'))
            ->orWhereHas('roles.permissions', fn ($p) => $p->where('name', $permission))
            ->orWhereHas('permissions', fn ($p) => $p->where('name', $permission)))
            ->get()->filter(fn (User $user) => $this->canDecide($user, $approval));
    }

    public function hasPending(string $type, Model $ref): bool
    {
        return ApprovalRequest::where('type', $type)->where('ref_type', strtolower(class_basename($ref)))
            ->where('ref_id', $ref->getKey())->where('status', 'pending')->exists();
    }

    public function canDecide(User $user, ApprovalRequest $approval): bool
    {
        return $user->can(self::TYPES[$approval->type]['permission'] ?? 'nothing') && $user->seesBranch($approval->branch_id)
            && $approval->requested_by !== $user->id;
    }

    /** @return list<string> এই ইউজার যেসব ধরনের সিদ্ধান্ত দিতে পারে */
    public function decidableTypes(User $user): array
    {
        return array_keys(array_filter(self::TYPES, fn ($type) => $user->can($type['permission'])));
    }

    public function approve(ApprovalRequest $approval, User $user, ?string $note): void
    {
        $this->decide($approval, $user, 'approved', $note, function (ApprovalRequest $approval) {
            [$class, $method] = self::TYPES[$approval->type]['handler'];
            app($class)->{$method}($approval);
        });
    }

    public function reject(ApprovalRequest $approval, User $user, string $note): void
    {
        $this->decide($approval, $user, 'rejected', $note);
    }

    /** যে অনুরোধ করেছে সে নিজে ফিরিয়ে নিতে পারে */
    public function cancel(ApprovalRequest $approval, User $user): void
    {
        if ($approval->requested_by !== $user->id) {
            throw new ConflictHttpException('শুধু যিনি অনুরোধ করেছেন তিনি ফিরিয়ে নিতে পারেন');
        }
        $this->decide($approval, $user, 'cancelled', null);
    }

    private function decide(ApprovalRequest $approval, User $user, string $status, ?string $note, ?callable $work = null): void
    {
        DB::transaction(function () use ($approval, $user, $status, $note, $work) {
            $approval = ApprovalRequest::lockForUpdate()->findOrFail($approval->id);
            if ($approval->status !== 'pending') {
                throw new ConflictHttpException('এই অনুরোধে আগেই সিদ্ধান্ত হয়েছে');
            }
            if ($work) {
                $work($approval);
            } elseif ($closed = self::TYPES[$approval->type]['closed'] ?? null) {
                app($closed[0])->{$closed[1]}($approval, $status, $user, $note);
            }
            $approval->update(['status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
            AuditLogger::log("approval_{$status}", $approval, ['status' => 'pending'], ['status' => $status, 'note' => $note]);
            Notify::user(User::find($approval->requested_by), "approval_{$status}",
                (self::LABELS[$approval->type] ?? $approval->type).' — '.($status === 'approved' ? 'অনুমোদন হয়েছে' : 'বাতিল হয়েছে')." (৳{$approval->amount})",
                $note, '/studio/billing/approvals');
        });
    }
}
