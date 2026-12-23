<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\JournalLine;
use App\Modules\Accounts\Models\Settlement;
use App\Modules\Accounts\Services\MoneyRouter;
use App\Modules\Accounts\Services\Wallets;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Panel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** স্টাফের হাতের নগদ: Studio (কার হাতে কত, জমা গ্রহণ) ও স্টাফ অ্যাপ (নিজের হিসাব, অফিসে জমা) */
class WalletController extends Controller
{
    use ApiResponse;

    public function __construct(private Wallets $wallets) {}

    // ── Studio ────────────────────────────────

    public function index(Request $request): JsonResponse
    {
        $balances = $this->wallets->balances();
        $pending = Settlement::where('status', 'pending')->groupBy('user_id')->selectRaw('user_id, SUM(amount) AS amount')->pluck('amount', 'user_id');
        $last = Settlement::where('status', 'approved')->groupBy('user_id')->selectRaw('user_id, MAX(decided_at) AS at')->pluck('at', 'user_id');
        $today = $this->today(array_keys($balances));
        $staffRoles = array_keys(array_filter(Panel::ROLES, fn ($panel) => $panel === Panel::STAFF));
        $users = User::withTrashed()->with(['roles:id,name', 'branch:id,name'])
            ->where(fn ($q) => $q->whereIn('id', array_keys(array_filter($balances)))->orWhereIn('id', $pending->keys())
                ->orWhere(fn ($w) => $w->whereNull('deleted_at')->where('status', 'active')->whereHas('roles', fn ($r) => $r->whereIn('name', $staffRoles))))
            ->when($request->user()->branch_id, fn ($q, $b) => $q->where('branch_id', $b))->orderBy('name')->get();
        $rows = $users->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'mobile' => $u->mobile, 'role' => $u->roles->first()?->name, 'branch' => $u->branch?->name,
            'balance' => $balances[$u->id] ?? 0, 'pending' => round((float) ($pending[$u->id] ?? 0), 2), 'today' => round((float) ($today[$u->id] ?? 0), 2),
            'last_settled_at' => isset($last[$u->id]) ? Carbon::parse($last[$u->id])->toIso8601String() : null])->sortByDesc('balance')->values();

        return $this->ok($rows, '', ['total' => round($rows->sum('balance'), 2), 'pending' => round($rows->sum('pending'), 2)]);
    }

    public function statement(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->seesBranch($user->branch_id), 404);

        return $this->ok($this->lines($request, $user));
    }

    public function settlements(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.status' => ['nullable', Rule::in(Settlement::STATUSES)], 'filter.user_id' => ['nullable', 'integer'], 'filter.from' => ['nullable', 'date'], 'filter.to' => ['nullable', 'date']])['filter'] ?? [];
        $query = $this->visible($request)
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->when($f['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('date', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('date', '<=', $v));
        $total = round((float) (clone $query)->where('status', 'approved')->sum('amount'), 2);
        $page = $query->with(['user:id,name', 'money:id,name', 'decider:id,name'])->orderByRaw("status = 'pending' desc")->latest('id')->paginate($this->perPage($request));

        return $this->ok($page->getCollection()->map(fn (Settlement $s) => self::row($s))->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'amount' => $total]);
    }

    /** স্টাফ অফিসে এসে টাকা দিলে সরাসরি গ্রহণ */
    public function receive(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->seesBranch($user->branch_id), 404);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'], 'money_account_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->notSelf($request, $user->id);
        $settlement = $this->wallets->receive($user, (float) $data['amount'], MoneyRouter::check($data['money_account_id'], $request->user()), $data['note'] ?? null, $request->user());

        return $this->ok(self::row($settlement), "জমা গ্রহণ হয়েছে ({$settlement->settlement_no})", [], 201);
    }

    public function approve(Request $request, int $settlement): JsonResponse
    {
        $settlement = $this->visible($request)->findOrFail($settlement);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'], 'money_account_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->notSelf($request, $settlement->user_id);
        $settlement = $this->wallets->approve($settlement, MoneyRouter::check($data['money_account_id'], $request->user()), (float) $data['amount'], $request->user(), $data['note'] ?? null);

        return $this->ok(self::row($settlement), 'জমা গ্রহণ হয়েছে');
    }

    public function reject(Request $request, int $settlement): JsonResponse
    {
        $this->wallets->reject($this->visible($request)->findOrFail($settlement), $request->user(), $request->validate(['note' => ['required', 'string', 'max:500']])['note']);

        return $this->ok(null, 'জমা ফেরত দেওয়া হয়েছে');
    }

    // ── স্টাফ অ্যাপ ────────────────────────────────

    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        $balance = $this->wallets->balance($user->id);
        $pending = $this->wallets->pending($user->id);

        return $this->ok(['balance' => $balance, 'pending' => $pending, 'free' => max(0, round($balance - $pending, 2)),
            'settlements' => Settlement::with(['money:id,name', 'decider:id,name', 'user:id,name'])->where('user_id', $user->id)->latest('id')->limit(10)->get()->map(fn (Settlement $s) => self::row($s))]);
    }

    public function myStatement(Request $request): JsonResponse
    {
        return $this->ok($this->lines($request, $request->user()));
    }

    public function submit(Request $request): JsonResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1', 'max:999999999'], 'note' => ['nullable', 'string', 'max:500']]);
        $settlement = $this->wallets->request($request->user(), (float) $data['amount'], $data['note'] ?? null);

        return $this->ok(self::row($settlement->load('user')), 'জমার খবর অফিসে গেছে। অফিস গ্রহণ করলে আপনার হাতের টাকা কমবে।', [], 201);
    }

    public function withdraw(Request $request, int $settlement): JsonResponse
    {
        $this->wallets->cancel(Settlement::where('user_id', $request->user()->id)->findOrFail($settlement));

        return $this->ok(null, 'জমা ফিরিয়ে নেওয়া হয়েছে');
    }

    // ────────────────────────────────

    public static function row(Settlement $s): array
    {
        return $s->only(['id', 'settlement_no', 'amount', 'status', 'note', 'decision_note']) + ['date' => $s->date->toDateString(), 'user' => $s->user?->only(['id', 'name']), 'money' => $s->money?->name,
            'decided_by' => $s->relationLoaded('decider') ? $s->decider?->name : null, 'decided_at' => $s->decided_at?->toIso8601String(), 'created_at' => $s->created_at->toIso8601String()];
    }

    /** শুরুর ব্যালেন্স ও প্রতিটা লেনদেন (নতুনটা আগে) */
    private function lines(Request $request, User $user): array
    {
        $p = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        [$from, $to] = [$p['from'] ?? today()->subDays(29)->toDateString(), $p['to'] ?? today()->toDateString()];
        $running = $opening = round((float) $this->wallets->lines($user->id)->where('date', '<', $from)->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) AS b')->value('b'), 2);
        $rows = $this->wallets->lines($user->id)->with('entry:id,entry_no,narration,type,created_at')->where('date', '>=', $from)->where('date', '<=', $to)->orderBy('date')->orderBy('id')->limit(2000)->get()
            ->map(function (JournalLine $l) use (&$running) {
                $running = round($running + $l->debit - $l->credit, 2);

                return ['id' => $l->id, 'date' => $l->date->toDateString(), 'at' => $l->entry->created_at->toIso8601String(), 'type' => $l->entry->type, 'note' => $l->entry->narration, 'in' => $l->debit, 'out' => $l->credit, 'balance' => $running];
            });

        return ['user' => $user->only(['id', 'name']), 'from' => $from, 'to' => $to, 'opening' => $opening, 'closing' => $running, 'in' => round($rows->sum('in'), 2), 'out' => round($rows->sum('out'), 2),
            'balance' => $this->wallets->balance($user->id), 'rows' => $rows->reverse()->values()];
    }

    /** আজ হাতে কত এলো */
    private function today(array $ids)
    {
        return $ids ? $this->wallets->all()->whereIn('party_id', $ids)->where('date', today()->toDateString())->groupBy('party_id')->selectRaw('party_id, SUM(debit) AS d')->pluck('d', 'party_id') : [];
    }

    private function visible(Request $request)
    {
        return Settlement::query()->when($request->user()->branch_id, fn ($q, $b) => $q->where('branch_id', $b));
    }

    /** নিজের হাতের টাকা নিজে বুঝে নেওয়া যায় না */
    private function notSelf(Request $request, int $userId): void
    {
        if ($userId === $request->user()->id && ! $request->user()->can('accounts.approve')) {
            throw ValidationException::withMessages(['amount' => 'নিজের জমা নিজে গ্রহণ করা যায় না']);
        }
    }
}
