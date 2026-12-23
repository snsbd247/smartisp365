<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Models\Customer;
use App\Modules\Support\Http\Controllers\ServesTicketFiles;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketAttachment;
use App\Modules\Support\Models\TicketCategory;
use App\Modules\Support\Services\TicketService;
use App\Modules\Support\Services\TicketView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** কাস্টমার পোর্টাল → সাপোর্ট: নিজের টিকেট, নতুন অভিযোগ, উত্তর, আবার খোলা, রেটিং */
class PortalTicketController extends Controller
{
    use ApiResponse, ServesTicketFiles;

    public function __construct(private TicketService $tickets) {}

    public function index(Request $request): JsonResponse
    {
        $page = Ticket::where('customer_id', $this->me($request)->id)->with(TicketView::LIST_RELATIONS)
            ->withCount(['comments' => fn ($q) => $q->where('is_internal', false)])
            ->when($request->boolean('active'), fn ($q) => $q->whereIn('status', Ticket::ACTIVE))
            ->latest('id')->paginate($this->perPage($request));

        return $this->ok(collect($page->items())->map(fn (Ticket $t) => TicketView::row($t)), '', [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $customer = $this->me($request)->load('services.package');

        return $this->ok([
            'categories' => TicketCategory::where('is_active', true)->whereNull('system_key')->orderBy('sort')->orderBy('id')->get(['id', 'name']),
            'services' => $customer->services->whereIn('status', ['active', 'suspended'])
                ->map(fn ($s) => ['id' => $s->id, 'username' => $s->username, 'package' => $s->package?->name])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $customer = $this->me($request);
        $data = $request->validate([
            'category_id' => ['required', 'integer'],
            'customer_service_id' => ['nullable', 'integer'],
            'subject' => ['nullable', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:3000'],
            'files' => ['nullable', 'array', 'max:'.TicketService::MAX_FILES],
            'files.*' => TicketService::FILE_RULES,
        ], ['category_id.required' => 'সমস্যার ধরন বাছুন', 'description.required' => 'সমস্যাটা লিখুন']);
        if (Ticket::where('customer_id', $customer->id)->where('created_at', '>=', today())->count() >= 10) {
            return $this->fail('আজ অনেকগুলো অভিযোগ দেওয়া হয়েছে — জরুরি হলে হটলাইনে ফোন করুন', 429);
        }
        $category = TicketCategory::whereNull('system_key')->find($data['category_id']);
        if (! $category) {
            return $this->fail('সমস্যার ধরন বাছুন', 422, ['category_id' => ['সমস্যার ধরন বাছুন']]);
        }
        // অগ্রাধিকার ধরন থেকে; কাস্টমার নিজে বাছাই করে না
        $ticket = $this->tickets->create(['customer_id' => $customer->id, 'priority' => null] + $data, 'portal', null, $request->file('files', []));

        return $this->ok(TicketView::detail($ticket->fresh(), false), "অভিযোগ জমা হয়েছে — টিকেট নম্বর {$ticket->number}", [], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->ok(TicketView::detail($this->find($request, $id), false));
    }

    public function comment(Request $request, int $id): JsonResponse
    {
        $ticket = $this->find($request, $id);
        abort_if($ticket->status === 'closed', 409, 'টিকেট বন্ধ — সমস্যা থাকলে আবার খুলুন');
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:3000'],
            'files' => ['nullable', 'array', 'max:'.TicketService::MAX_FILES],
            'files.*' => TicketService::FILE_RULES,
        ]);
        $this->tickets->comment($ticket, $data['body'] ?? null, false, $request->file('files', []), null, $this->me($request));

        return $this->ok(TicketView::detail($ticket->fresh(), false), 'উত্তর পাঠানো হয়েছে', [], 201);
    }

    public function reopen(Request $request, int $id): JsonResponse
    {
        $ticket = $this->find($request, $id);
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => 'কী সমস্যা হচ্ছে লিখুন']);
        $this->tickets->changeStatus($ticket, 'open', null, $data['note'], $this->me($request));

        return $this->ok(TicketView::detail($ticket->fresh(), false), 'টিকেট আবার খোলা হয়েছে');
    }

    public function rate(Request $request, int $id): JsonResponse
    {
        $ticket = $this->find($request, $id);
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->tickets->rate($ticket, $data['rating'], $data['note'] ?? null, null, $this->me($request));

        return $this->ok(TicketView::detail($ticket->fresh(), false), 'ধন্যবাদ, আপনার মতামত জমা হয়েছে');
    }

    public function file(Request $request, TicketAttachment $attachment): Response
    {
        $this->find($request, $attachment->ticket_id);
        abort_if($attachment->comment?->is_internal, 404);

        return $this->fileResponse($attachment);
    }

    private function find(Request $request, int $id): Ticket
    {
        return Ticket::withoutGlobalScopes()->where('customer_id', $this->me($request)->id)->findOrFail($id);
    }

    private function me(Request $request): Customer
    {
        return Customer::withoutGlobalScopes()->findOrFail($request->user()->id);
    }
}
