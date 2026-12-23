<?php

namespace App\Modules\Support\Services;

use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketAttachment;
use Illuminate\Database\Eloquent\Model;

/** টিকেটের তালিকা ও বিস্তারিতের JSON (Studio, স্টাফ, রিসেলার একই কাঠামো পায়) */
final class TicketView
{
    public const LIST_RELATIONS = ['category:id,name', 'customer:id,code,name,mobile', 'area:id,name', 'zone:id,name', 'assignee:id,name'];

    public static function row(Ticket $t): array
    {
        return [
            'id' => $t->id,
            'number' => $t->number,
            'subject' => $t->subject,
            'priority' => $t->priority,
            'status' => $t->status,
            'source' => $t->source,
            'category' => $t->category?->only(['id', 'name']),
            'customer' => $t->customer?->only(['id', 'code', 'name', 'mobile']),
            'area' => $t->area?->name ?? $t->zone?->name,
            'branch_id' => $t->branch_id,
            'assignee' => $t->assignee?->only(['id', 'name']),
            'sla_due_at' => $t->sla_due_at?->toIso8601String(),
            'overdue' => $t->isOverdue(),
            'sla_breached' => $t->sla_breached_at !== null,
            'rating' => $t->rating,
            'comments_count' => $t->comments_count,
            'created_at' => $t->created_at?->toIso8601String(),
            'updated_at' => $t->updated_at?->toIso8601String(),
            'resolved_at' => $t->resolved_at?->toIso8601String(),
            'closed_at' => $t->closed_at?->toIso8601String(),
        ];
    }

    /** $office = false (রিসেলার/কাস্টমার) হলে অফিসের নোট আর অ্যাসাইনের নোট বাদ */
    public static function detail(Ticket $t, bool $office): array
    {
        $t->loadMissing(['customer.area', 'customer.zone', 'service.package', 'category', 'assignee', 'creator', 'zone', 'area', 'branch',
            'events.user', 'events.customer', 'comments.user', 'comments.customer', 'attachments']);
        $comments = $office ? $t->comments : $t->comments->where('is_internal', false);
        $visible = $comments->pluck('id')->all();
        $files = $t->attachments->filter(fn (TicketAttachment $a) => $a->comment_id === null || in_array($a->comment_id, $visible))
            ->groupBy(fn (TicketAttachment $a) => $a->comment_id ?? 0);
        $file = fn (TicketAttachment $a) => ['id' => $a->id, 'name' => $a->name, 'mime' => $a->mime, 'size' => $a->size];

        $timeline = $t->events->map(fn ($e) => [
            'kind' => 'event', 'key' => "e{$e->id}", 'type' => $e->type, 'old' => $e->old_value, 'new' => $e->new_value,
            'note' => $office || $e->type !== 'assigned' ? $e->note : null, 'by' => self::who($e), 'at' => $e->created_at?->toIso8601String(),
        ])->concat($comments->map(fn ($c) => [
            'kind' => 'comment', 'key' => "c{$c->id}", 'body' => $c->body, 'internal' => $c->is_internal, 'by' => self::who($c),
            'at' => $c->created_at?->toIso8601String(), 'files' => ($files[$c->id] ?? collect())->map($file)->values(),
        ]))->sortBy('at')->values();

        $customer = $t->customer;
        $service = $t->service;

        return array_merge(self::row($t), [
            'description' => $t->description,
            'customer' => $customer ? $customer->only(['id', 'code', 'name', 'mobile', 'alt_mobile', 'address', 'status']) + [
                'area' => $customer->area?->name, 'zone' => $customer->zone?->name,
            ] : null,
            'service' => $service ? ['id' => $service->id, 'username' => $service->username, 'status' => $service->status,
                'package' => $service->package?->name, 'expiry_at' => $service->expiry_at?->toIso8601String()] : null,
            'zone' => $t->zone?->name,
            'branch' => $t->branch?->name,
            'creator' => $t->creator?->name,
            'assigned_at' => $t->assigned_at?->toIso8601String(),
            'rating_note' => $t->rating_note,
            'rated_at' => $t->rated_at?->toIso8601String(),
            'files' => ($files[0] ?? collect())->map($file)->values(),
            'timeline' => $timeline,
        ]);
    }

    /** @return array{type: string, name: string}|null */
    private static function who(Model $m): ?array
    {
        if ($m->user) {
            return ['type' => 'user', 'name' => $m->user->name];
        }

        return $m->customer ? ['type' => 'customer', 'name' => $m->customer->name] : null;
    }
}
