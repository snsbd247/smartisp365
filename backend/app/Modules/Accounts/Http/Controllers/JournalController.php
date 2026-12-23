<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\JournalEntry;
use App\Modules\Accounts\Services\AccountReports;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Xlsx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Studio → অ্যাকাউন্টস → জার্নাল ও রিপোর্ট */
class JournalController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['filter.type' => ['nullable', 'string', 'max:20'], 'filter.account_id' => ['nullable', 'integer'], 'filter.from' => ['nullable', 'date'],
            'filter.to' => ['nullable', 'date'], 'filter.search' => ['nullable', 'string', 'max:100']])['filter'] ?? [];
        $page = $this->entries($request)->with(['lines.account:id,code,name', 'creator:id,name'])
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['account_id'] ?? null, fn ($q, $v) => $q->whereHas('lines', fn ($l) => $l->where('account_id', $v)))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('date', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('date', '<=', $v))
            ->when(trim($f['search'] ?? ''), function ($q, $v) {
                $like = '%'.addcslashes($v, '%_\\').'%';
                $q->where(fn ($w) => $w->where('entry_no', 'like', $like)->orWhere('narration', 'like', $like));
            })->latest('date')->latest('id')->paginate($this->perPage($request));
        $parties = AccountReports::parties($page->getCollection()->flatMap->lines);

        return $this->ok($page->getCollection()->map(fn (JournalEntry $e) => $this->row($e, $parties))->all(), '',
            ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    public function show(Request $request, int $entry): JsonResponse
    {
        $entry = $this->entries($request)->with(['lines.account:id,code,name', 'creator:id,name'])->findOrFail($entry);

        return $this->ok($this->row($entry, AccountReports::parties($entry->lines)));
    }

    public function report(Request $request, AccountReports $reports, string $report): JsonResponse
    {
        return $this->ok($reports->build($report, $this->params($request), $request->user()));
    }

    public function export(Request $request, AccountReports $reports, string $report): BinaryFileResponse
    {
        $data = $reports->build($report, $this->params($request), $request->user());
        AuditLogger::log('report_exported', null, [], ['report' => "accounts_{$report}", 'rows' => count($data['rows'])]);
        $columns = $data['columns'];
        $rows = array_map(fn ($row) => array_map(fn ($c) => $row[$c['key']] ?? '', $columns), $data['rows']);
        if ($data['totals']) {
            $rows[] = array_map(fn ($c, $i) => $i === 0 ? 'মোট' : ($data['totals'][$c['key']] ?? ''), $columns, array_keys($columns));
        }
        $day = fn (string $d) => Carbon::parse($d)->format('d-m-Y');
        $before = [[$data['title']], [$data['period'] ? "সময়কাল: {$day($data['period']['from'])} থেকে {$day($data['period']['to'])}" : 'তারিখ: '.$day($data['as_of'] ?? today()->toDateString())], ['তৈরি: '.now()->format('d-m-Y h:i A')]];

        return Xlsx::download("accounts-{$report}-".now()->format('Y-m-d').'.xlsx', array_column($columns, 'label'), $rows, $before);
    }

    private function entries(Request $request)
    {
        return JournalEntry::query()->when($request->user()->branch_id, fn ($q, $b) => $q->where('branch_id', $b));
    }

    private function row(JournalEntry $e, array $parties): array
    {
        return $e->only(['id', 'entry_no', 'type', 'narration', 'source']) + ['date' => $e->date->toDateString(), 'by' => $e->creator?->name, 'created_at' => $e->created_at->toIso8601String(),
            'amount' => round((float) $e->lines->sum('debit'), 2),
            'lines' => $e->lines->sortByDesc('debit')->values()->map(fn ($l) => ['account_id' => $l->account_id, 'code' => $l->account->code, 'account' => $l->account->name,
                'party' => $parties["{$l->party_type}:{$l->party_id}"] ?? null, 'debit' => $l->debit, 'credit' => $l->credit])];
    }

    private function params(Request $request): array
    {
        return $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'branch_id' => ['nullable', 'integer'], 'account_id' => ['nullable', 'integer', 'exists:accounts,id']]);
    }
}
