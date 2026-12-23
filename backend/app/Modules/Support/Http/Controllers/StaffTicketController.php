<?php

namespace App\Modules\Support\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\BranchScope;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketAttachment;
use App\Modules\Support\Services\TicketService;
use App\Modules\Support\Services\TicketView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * স্টাফ অ্যাপ → আজকের কাজ: শুধু নিজের নামে দেওয়া টিকেট (ব্রাঞ্চ/এলাকার সীমা এখানে খাটে না — যাকে দেওয়া হয়েছে সে দেখবে)।
 * কাজ শুরু, সমাধান (কী করা হলো লিখে), মন্তব্য ও ছবি।
 */
class StaffTicketController extends Controller
{
    use ApiResponse, ServesTicketFiles;

    public function __construct(private TicketService $tickets) {}

    public function index(Request $request): JsonResponse
    {
        $done = $request->boolean('done');
        $tickets = $this->mine($request)->with(TicketView::LIST_RELATIONS)
            ->when($done, fn ($q) => $q->whereIn('status', ['resolved', 'closed'])->where('resolved_at', '>=', now()->subDays(7))->latest('resolved_at'),
                fn ($q) => $q->whereIn('status', Ticket::ACTIVE)->orderBy('sla_due_at')->orderBy('id'))
            ->limit(100)->get();

        return $this->ok($tickets->map(fn (Ticket $t) => TicketView::row($t)));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->ok(TicketView::detail($this->find($request, $id), true));
    }

    public function status(Request $request, int $id): JsonResponse
    {
        $ticket = $this->find($request, $id);
        $data = $request->validate(['status' => ['required', Rule::in(['in_progress', 'resolved'])], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->tickets->changeStatus($ticket, $data['status'], $request->user(), $data['note'] ?? null);

        return $this->ok(TicketView::detail($this->find($request, $id), true), $data['status'] === 'resolved' ? 'কাজ শেষ হিসেবে জমা হয়েছে' : 'কাজ শুরু হয়েছে');
    }

    public function comment(Request $request, int $id): JsonResponse
    {
        $ticket = $this->find($request, $id);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'internal' => ['nullable', 'boolean'],
            'files' => ['nullable', 'array', 'max:'.TicketService::MAX_FILES],
            'files.*' => TicketService::FILE_RULES,
        ]);
        $this->tickets->comment($ticket, $data['body'] ?? null, $request->boolean('internal', true), $request->file('files', []), $request->user());

        return $this->ok(TicketView::detail($this->find($request, $id), true), 'মন্তব্য যোগ হয়েছে', [], 201);
    }

    public function file(Request $request, TicketAttachment $attachment): Response
    {
        $this->find($request, $attachment->ticket_id);

        return $this->fileResponse($attachment);
    }

    private function mine(Request $request): Builder
    {
        return Ticket::withoutGlobalScope(BranchScope::class)->where('assigned_to', $request->user()->id);
    }

    private function find(Request $request, int $id): Ticket
    {
        // কাস্টমারও সীমার বাইরে হতে পারে (অন্য এলাকার কাজ দেওয়া হলে), তাই scope ছাড়া
        return $this->mine($request)->with([
            'customer' => fn ($q) => $q->withoutGlobalScopes(),
            'service' => fn ($q) => $q->withoutGlobalScopes(),
        ])->findOrFail($id);
    }
}
