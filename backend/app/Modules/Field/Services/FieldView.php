<?php

namespace App\Modules\Field\Services;

use App\Modules\Field\Models\ConnectionRequest;
use App\Modules\Field\Models\FieldEvent;
use App\Modules\Field\Models\Outage;
use App\Modules\Field\Models\ServiceRequest;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Field\Models\WorkOrderPhoto;
use App\Modules\Inventory\Models\StockMovement;

/** আবেদন, ওয়ার্ক অর্ডার ও সমস্যার JSON */
final class FieldView
{
    public const ORDER_RELATIONS = ['assignee:id,name', 'area:id,name', 'zone:id,name'];

    public const REQUEST_RELATIONS = ['area:id,name', 'zone:id,name', 'branch:id,name', 'package:id,name,price'];

    public const SERVICE_RELATIONS = ['customer:id,code,name,mobile,address,status,branch_id', 'service:id,username,status,package_id', 'fromPackage:id,name', 'toPackage:id,name', 'newZone:id,name', 'newArea:id,name', 'order.assignee:id,name'];

    public static function order(WorkOrder $o): array
    {
        return $o->only(['id', 'number', 'type', 'title', 'is_urgent', 'status', 'contact_name', 'contact_mobile', 'address', 'lat', 'lng', 'branch_id',
            'customer_id', 'connection_request_id', 'ticket_id', 'failed_visits', 'checkin_distance']) + [
                'area' => $o->area?->name ?? $o->zone?->name, 'assignee' => $o->assignee?->only(['id', 'name']), 'overdue' => $o->isOverdue(),
                'scheduled_at' => $o->scheduled_at?->toIso8601String(), 'checkin_at' => $o->checkin_at?->toIso8601String(),
                'completed_at' => $o->completed_at?->toIso8601String(), 'created_at' => $o->created_at->toIso8601String(),
                'no_gps' => $o->checkin_at !== null && $o->checkin_lat === null,
                'far' => $o->checkin_distance !== null && $o->checkin_distance > FieldSettings::get('checkin_radius'),
                'otp' => $o->otp_verified_at !== null ? 'verified' : ($o->otp_skip ? 'skipped' : null),
            ];
    }

    public static function orderDetail(WorkOrder $o): array
    {
        $o->loadMissing(['events.user', 'photos', 'materials.product:id,name,unit', 'materials.serial:id,serial', 'creator', 'completer', 'request.package', 'ticket',
            'customer' => fn ($q) => $q->withoutGlobalScopes(), 'customer.services' => fn ($q) => $q->withoutGlobalScopes(), 'customer.services.package']);

        return self::order($o) + $o->only(['description', 'checkin_lat', 'checkin_lng', 'checkin_accuracy', 'result', 'completion_note', 'otp_skip']) + [
            'otp_state' => app(WorkOrderService::class)->otpState($o), 'photo_required' => (bool) FieldSettings::get('photo_required'),
            'creator' => $o->creator?->name, 'completed_by' => $o->completer?->name,
            'request' => $o->request ? $o->request->only(['id', 'number', 'status', 'note']) + ['package' => $o->request->package?->name] : null,
            'ticket' => $o->ticket?->only(['id', 'number', 'subject', 'status', 'description']),
            'customer' => $o->customer ? $o->customer->only(['id', 'code', 'name', 'mobile', 'alt_mobile', 'address', 'status']) + [
                'services' => $o->customer->services->map(fn ($s) => ['id' => $s->id, 'package' => $s->package?->name, 'username' => $s->username, 'status' => $s->status])->values(),
            ] : null,
            'photos' => $o->photos->map(fn (WorkOrderPhoto $p) => $p->only(['id', 'name', 'mime', 'size']))->values(),
            'materials' => $o->materials->map(fn (StockMovement $m) => ['id' => $m->id, 'product' => $m->product?->name, 'unit' => $m->product?->unit,
                'quantity' => -$m->quantity, 'serial' => $m->serial?->serial])->values(),
            'timeline' => self::events($o->events),
        ];
    }

    public static function request(ConnectionRequest $r): array
    {
        return $r->only(['id', 'number', 'name', 'mobile', 'alt_mobile', 'address', 'lat', 'lng', 'source', 'status', 'note', 'branch_id', 'zone_id', 'area_id', 'survey', 'reject_reason', 'customer_id']) + [
            'area' => $r->area?->name, 'zone' => $r->zone?->name, 'branch' => $r->branch?->name, 'package' => $r->package?->only(['id', 'name', 'price']),
            'created_at' => $r->created_at->toIso8601String(), 'approved_at' => $r->approved_at?->toIso8601String(), 'closed_at' => $r->closed_at?->toIso8601String(),
        ];
    }

    public static function requestDetail(ConnectionRequest $r): array
    {
        $r->loadMissing([...self::REQUEST_RELATIONS, 'events.user', 'creator', 'customer.services.package', 'orders' => fn ($q) => $q->withoutGlobalScopes(), 'orders.assignee']);

        return self::request($r) + [
            'creator' => $r->creator?->name,
            'customer' => $r->customer ? $r->customer->only(['id', 'code', 'name', 'status']) + [
                'services' => $r->customer->services->map(fn ($s) => ['id' => $s->id, 'package' => $s->package?->name, 'username' => $s->username, 'status' => $s->status])->values()] : null,
            'orders' => $r->orders->sortBy('id')->map(fn (WorkOrder $o) => self::order($o))->values(),
            'timeline' => self::events($r->events),
        ];
    }

    /** কাস্টমারের অনুরোধ; $portal = কাস্টমার নিজে দেখলে (অফিসের ভেতরের তথ্য বাদ) */
    public static function service(ServiceRequest $r, bool $portal = false): array
    {
        $order = $r->order;

        return $r->only(['id', 'number', 'type', 'status', 'note', 'old_fee', 'new_fee', 'old_address', 'new_address', 'lat', 'lng', 'charge', 'reply']) + [
            'from' => $r->fromPackage?->name, 'to' => $r->toPackage?->name, 'username' => $r->service?->username,
            'place' => implode(', ', array_filter([$r->newArea?->name, $r->newZone?->name])) ?: null,
            'preferred_date' => $r->preferred_date?->toDateString(),
            'visit' => $order ? ['status' => $order->status, 'scheduled_at' => $order->scheduled_at?->toIso8601String(), 'staff' => $order->assignee?->name] : null,
            'created_at' => $r->created_at->toIso8601String(), 'decided_at' => $r->decided_at?->toIso8601String(), 'closed_at' => $r->closed_at?->toIso8601String(),
        ] + ($portal ? [] : [
            'customer' => $r->customer?->only(['id', 'code', 'name', 'mobile', 'address', 'status', 'branch_id']),
            'new_zone_id' => $r->new_zone_id, 'new_area_id' => $r->new_area_id,
            'permission' => ServiceRequestService::permission($r),
        ]);
    }

    public static function serviceDetail(ServiceRequest $r): array
    {
        $r->loadMissing([...self::SERVICE_RELATIONS, 'decider', 'events.user', 'invoice', 'toPackage']);

        return self::service($r) + [
            'decided_by' => $r->decider?->name, 'order' => $r->order ? self::order($r->order) : null,
            'invoice' => $r->invoice?->only(['id', 'number', 'total', 'due', 'status']),
            'timeline' => self::events($r->events),
        ];
    }

    public static function outage(Outage $o): array
    {
        return $o->only(['id', 'kind', 'title', 'message', 'scope_type', 'scope', 'scope_label', 'affected', 'resolution']) + [
            'by' => $o->creator?->name, 'resolved_by' => $o->resolver?->name, 'starts_at' => $o->starts_at->toIso8601String(),
            'expected_at' => $o->expected_at?->toIso8601String(), 'resolved_at' => $o->resolved_at?->toIso8601String(),
        ];
    }

    private static function events($events): array
    {
        return $events->sortBy('id')->map(fn (FieldEvent $e) => ['id' => $e->id, 'type' => $e->type, 'old' => $e->old_value, 'new' => $e->new_value, 'note' => $e->note,
            'by' => $e->user?->name, 'at' => $e->created_at?->toIso8601String()])->values()->all();
    }
}
