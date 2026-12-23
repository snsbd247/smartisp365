<?php

namespace App\Modules\Support\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketAttachment;
use App\Modules\Support\Models\TicketCategory;
use App\Modules\Support\Services\TicketService;
use App\Modules\Support\Services\TicketSettings;
use App\Modules\Support\Services\TicketView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Studio → সাপোর্ট → টিকেট (`tickets.view` দেখা, `tickets.manage` বাকি সব) */
class TicketController extends Controller
{
    use ApiResponse, ServesTicketFiles;

    public function __construct(private TicketService $tickets) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->query($request)->paginate($this->perPage($request));

        return $this->ok(collect($page->items())->map(fn (Ticket $t) => TicketView::row($t)), '', [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ]);
    }

    /** মেনুর ব্যাজ ও ট্যাবের সংখ্যা */
    public function counts(Request $request): JsonResponse
    {
        $active = fn () => Ticket::whereIn('status', Ticket::ACTIVE);

        return $this->ok([
            'active' => $active()->count(),
            'unassigned' => $active()->whereNull('assigned_to')->count(),
            'overdue' => $active()->where('sla_due_at', '<', now())->count(),
            'mine' => $active()->where('assigned_to', $request->user()->id)->count(),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        return $this->ok([
            'categories' => TicketCategory::orderBy('sort')->orderBy('id')->get(['id', 'name', 'priority', 'sla_hours', 'is_active']),
            'assignees' => $this->tickets->assignees($request->user()),
            'moves' => TicketService::MOVES,
            'sla' => TicketSettings::all(),
        ]);
    }

    public function show(Ticket $ticket): JsonResponse
    {
        return $this->ok(TicketView::detail($ticket, true));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'customer_service_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'priority' => ['nullable', Rule::in(Ticket::PRIORITIES)],
            'subject' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'assigned_to' => ['nullable', 'integer'],
            'source' => ['nullable', Rule::in(['phone', 'office', 'staff'])],
            'branch_id' => ['nullable', 'integer'],
            'zone_id' => ['nullable', 'integer'],
            'area_id' => ['nullable', 'integer'],
            'files' => ['nullable', 'array', 'max:'.TicketService::MAX_FILES],
            'files.*' => TicketService::FILE_RULES,
        ]);
        $ticket = $this->tickets->create($data, $data['source'] ?? 'phone', $request->user(), $request->file('files', []));

        return $this->ok(TicketView::detail($ticket->fresh(), true), "টিকেট {$ticket->number} খোলা হয়েছে", [], 201);
    }

    public function update(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['sometimes', 'nullable', 'integer'],
            'priority' => ['sometimes', Rule::in(Ticket::PRIORITIES)],
            'subject' => ['sometimes', 'nullable', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);
        $this->tickets->update($ticket, $data, $request->user());

        return $this->ok(TicketView::detail($ticket->fresh(), true), 'টিকেট আপডেট হয়েছে');
    }

    public function assign(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate(['assigned_to' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:500']]);
        $assignee = empty($data['assigned_to']) ? null : User::findOrFail($data['assigned_to']);
        $this->tickets->assign($ticket, $assignee, $request->user(), $data['note'] ?? null);

        return $this->ok(TicketView::detail($ticket->fresh(), true), $assignee ? "{$assignee->name} কে দেওয়া হয়েছে" : 'দায়িত্ব সরানো হয়েছে');
    }

    public function status(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(Ticket::STATUSES)], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->tickets->changeStatus($ticket, $data['status'], $request->user(), $data['note'] ?? null);

        return $this->ok(TicketView::detail($ticket->fresh(), true), 'অবস্থা বদলানো হয়েছে');
    }

    public function comment(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'internal' => ['nullable', 'boolean'],
            'files' => ['nullable', 'array', 'max:'.TicketService::MAX_FILES],
            'files.*' => TicketService::FILE_RULES,
        ]);
        $this->tickets->comment($ticket, $data['body'] ?? null, $request->boolean('internal', true), $request->file('files', []), $request->user());

        return $this->ok(TicketView::detail($ticket->fresh(), true), 'মন্তব্য যোগ হয়েছে', [], 201);
    }

    public function rate(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->tickets->rate($ticket, $data['rating'], $data['note'] ?? null, $request->user());

        return $this->ok(TicketView::detail($ticket->fresh(), true), 'রেটিং রাখা হয়েছে');
    }

    public function file(TicketAttachment $attachment): Response
    {
        Ticket::findOrFail($attachment->ticket_id); // সীমার বাইরের টিকেট হলে 404

        return $this->fileResponse($attachment);
    }

    private function query(Request $request): Builder
    {
        $f = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.status' => ['nullable', Rule::in([...Ticket::STATUSES, 'active', 'all'])],
            'filter.priority' => ['nullable', Rule::in(Ticket::PRIORITIES)],
            'filter.category_id' => ['nullable', 'integer'],
            'filter.customer_id' => ['nullable', 'integer'],
            'filter.zone_id' => ['nullable', 'integer'],
            'filter.area_id' => ['nullable', 'integer'],
            'filter.assigned' => ['nullable', 'regex:/^(me|none|\d+)$/'],
            'filter.overdue' => ['nullable', 'boolean'],
            'filter.source' => ['nullable', Rule::in(Ticket::SOURCES)],
            'filter.search' => ['nullable', 'string', 'max:100'],
            'filter.from' => ['nullable', 'date'],
            'filter.to' => ['nullable', 'date'],
        ])['filter'] ?? [];
        $status = $f['status'] ?? 'active';
        $overdue = filter_var($f['overdue'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $me = $request->user()->id;

        return Ticket::with(TicketView::LIST_RELATIONS)->withCount('comments')
            ->when($status === 'active' || $overdue, fn ($q) => $q->whereIn('status', Ticket::ACTIVE))
            ->when(in_array($status, Ticket::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when($overdue, fn ($q) => $q->where('sla_due_at', '<', now()))
            ->when($f['priority'] ?? null, fn ($q, $v) => $q->where('priority', $v))
            ->when($f['category_id'] ?? null, fn ($q, $v) => $q->where('category_id', $v))
            ->when($f['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($f['source'] ?? null, fn ($q, $v) => $q->where('source', $v))
            ->when($f['zone_id'] ?? null, fn ($q, $v) => $q->where('zone_id', $v))
            ->when($f['area_id'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('area_id', $v)
                ->orWhereIn('area_id', Area::select('id')->where('parent_id', $v))))
            ->when($f['assigned'] ?? null, fn ($q, $v) => match ($v) {
                'me' => $q->where('assigned_to', $me),
                'none' => $q->whereNull('assigned_to'),
                default => $q->where('assigned_to', (int) $v),
            })
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()->startOfDay()))
            ->when(trim((string) ($f['search'] ?? '')), function ($q, $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('subject', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('code', 'like', $like)->orWhere('name', 'like', $like)->orWhere('mobile', 'like', $like)));
            })
            // কাজ বাকি থাকলে যার সময় আগে শেষ সে আগে; বাকিগুলো নতুন আগে
            ->when($status === 'active' || $overdue, fn ($q) => $q->orderBy('sla_due_at')->orderBy('id'), fn ($q) => $q->latest('id'));
    }
}
