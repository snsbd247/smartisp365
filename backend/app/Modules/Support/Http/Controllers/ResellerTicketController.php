<?php

namespace App\Modules\Support\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketAttachment;
use App\Modules\Support\Models\TicketCategory;
use App\Modules\Support\Services\TicketService;
use App\Modules\Support\Services\TicketView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * রিসেলার প্যানেল → টিকেট: শুধু নিজের কাস্টমারের (BranchScope → reseller_id)।
 * নতুন টিকেট, মন্তব্য ও ছবি, সমাধানের পর সমস্যা ফিরলে আবার খোলা। অফিসের নোট দেখে না, কাউকে দায়িত্ব দিতে পারে না।
 */
class ResellerTicketController extends Controller
{
    use ApiResponse, ServesTicketFiles;

    public function __construct(private TicketService $tickets) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.status' => ['nullable', Rule::in([...Ticket::STATUSES, 'active', 'all'])],
            'filter.customer_id' => ['nullable', 'integer'],
            'filter.search' => ['nullable', 'string', 'max:100'],
        ])['filter'] ?? [];
        $status = $f['status'] ?? 'all';
        $page = Ticket::with(TicketView::LIST_RELATIONS)
            ->withCount(['comments' => fn ($q) => $q->where('is_internal', false)])
            ->when($status === 'active', fn ($q) => $q->whereIn('status', Ticket::ACTIVE))
            ->when(in_array($status, Ticket::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when($f['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when(trim((string) ($f['search'] ?? '')), function ($q, $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('subject', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('code', 'like', $like)->orWhere('name', 'like', $like)->orWhere('mobile', 'like', $like)));
            })
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok(collect($page->items())->map(fn (Ticket $t) => TicketView::row($t)), '', [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ]);
    }

    public function options(): JsonResponse
    {
        return $this->ok(['categories' => TicketCategory::where('is_active', true)->orderBy('sort')->orderBy('id')->get(['id', 'name', 'priority'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'customer_service_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'priority' => ['nullable', Rule::in(Ticket::PRIORITIES)],
            'subject' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'files' => ['nullable', 'array', 'max:'.TicketService::MAX_FILES],
            'files.*' => TicketService::FILE_RULES,
        ]);
        $ticket = $this->tickets->create($data, 'reseller', $request->user(), $request->file('files', []));

        return $this->ok(TicketView::detail($ticket->fresh(), false), "টিকেট {$ticket->number} খোলা হয়েছে", [], 201);
    }

    public function show(Ticket $ticket): JsonResponse
    {
        return $this->ok(TicketView::detail($ticket, false));
    }

    public function comment(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'files' => ['nullable', 'array', 'max:'.TicketService::MAX_FILES],
            'files.*' => TicketService::FILE_RULES,
        ]);
        $this->tickets->comment($ticket, $data['body'] ?? null, false, $request->file('files', []), $request->user());

        return $this->ok(TicketView::detail($ticket->fresh(), false), 'মন্তব্য যোগ হয়েছে', [], 201);
    }

    /** সমাধানের পর সমস্যা আবার হলে */
    public function reopen(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);
        $this->tickets->changeStatus($ticket, 'open', $request->user(), $data['note']);

        return $this->ok(TicketView::detail($ticket->fresh(), false), 'টিকেট আবার খোলা হয়েছে');
    }

    public function file(TicketAttachment $attachment): Response
    {
        Ticket::findOrFail($attachment->ticket_id); // নিজের কাস্টমারের টিকেট না হলে 404
        abort_if($attachment->comment?->is_internal, 404);

        return $this->fileResponse($attachment);
    }
}
