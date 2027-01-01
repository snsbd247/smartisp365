<?php

namespace App\Modules\Report\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Xlsx;
use App\Modules\Report\Models\ReportTemplate;
use App\Modules\Report\Services\ExecutiveReport;
use App\Modules\Report\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** /studio/reports/{report} — স্ক্রিন ও প্রিন্টের জন্য JSON, /export এ একই রিপোর্ট Excel এ */
class ReportController extends Controller
{
    use ApiResponse;

    /** স্ক্রিনে এর বেশি সারি পাঠানো হয় না; পুরোটা Excel এ */
    private const SCREEN_ROWS = 2000;

    /** সর্বোচ্চ কত দিনের রিপোর্ট */
    private const MAX_DAYS = 366;

    public function __construct(private ReportService $reports) {}

    public function show(Request $request, string $report): JsonResponse
    {
        $data = $this->pick($this->reports->build($report, $this->params($request), $request->user()), $request);
        $data['total_rows'] = count($data['rows']);
        $data['truncated'] = $data['total_rows'] > self::SCREEN_ROWS;
        $data['rows'] = array_slice($data['rows'], 0, self::SCREEN_ROWS);

        return $this->ok($data);
    }

    /** সেভ করা রিপোর্ট: নিজের সব, আর সবার জন্য খোলা যেগুলো */
    public function templates(Request $request): JsonResponse
    {
        $rows = ReportTemplate::visible($request->user())->with('creator:id,name')->orderBy('report')->orderBy('name')->get();

        return $this->ok($rows->map(fn (ReportTemplate $r) => $r->only(['id', 'name', 'report', 'params', 'columns', 'period', 'is_shared', 'note']) + [
            'by' => $r->creator?->name, 'mine' => $r->created_by === $request->user()->id,
        ]));
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $data = $this->templateRules($request);
        $template = ReportTemplate::create($data + ['created_by' => $request->user()->id]);
        AuditLogger::log('report_template_saved', $template, [], ['name' => $template->name, 'report' => $template->report]);

        return $this->ok($template->only(['id', 'name', 'report']), 'রিপোর্টটি সেভ হয়েছে', [], 201);
    }

    public function updateTemplate(Request $request, int $template): JsonResponse
    {
        $model = $this->ownTemplate($request, $template);
        $model->update($this->templateRules($request));

        return $this->ok($model->only(['id', 'name', 'report']), 'সেভ করা রিপোর্ট বদলানো হয়েছে');
    }

    public function destroyTemplate(Request $request, int $template): JsonResponse
    {
        $model = $this->ownTemplate($request, $template);
        AuditLogger::log('report_template_deleted', $model, [], ['name' => $model->name]);
        $model->delete();

        return $this->ok(null, 'সেভ করা রিপোর্ট মুছে ফেলা হয়েছে');
    }

    private function ownTemplate(Request $request, int $id): ReportTemplate
    {
        $model = ReportTemplate::findOrFail($id);
        abort_unless($model->created_by === $request->user()->id, 403, 'এটি অন্যের সেভ করা রিপোর্ট');

        return $model;
    }

    private function templateRules(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'report' => ['required', Rule::in(ReportService::KEYS)],
            'params' => ['nullable', 'array'],
            'columns' => ['nullable', 'array', 'max:60'],
            'columns.*' => ['string', 'max:40'],
            'period' => ['nullable', 'in:this_month,last_month,last30,next7,custom'],
            'is_shared' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['name.required' => 'একটা নাম দিন']);
    }

    /** মালিকের ড্যাশবোর্ড */
    public function executive(Request $request, ExecutiveReport $report): JsonResponse
    {
        return $this->ok($report->build($request->user()));
    }

    public function export(Request $request, string $report): BinaryFileResponse
    {
        set_time_limit(600);
        $params = $this->params($request);
        $data = $this->pick($this->reports->build($report, $params, $request->user()), $request);
        AuditLogger::log('report_exported', null, [], ['report' => $report, 'rows' => count($data['rows'])] + $params);

        $columns = $data['columns'];
        $rows = (function () use ($data, $columns) {
            foreach ($data['rows'] as $row) {
                yield array_map(fn ($c) => $this->cell($c['type'], $row[$c['key']] ?? null), $columns);
            }
            if ($data['totals']) {
                yield array_map(fn ($c, $i) => $i === 0 ? 'মোট' : (array_key_exists($c['key'], $data['totals']) ? $data['totals'][$c['key']] : ''),
                    $columns, array_keys($columns));
            }
        })();

        $before = [[$data['title']]];
        if ($data['period']) {
            $before[] = ['সময়কাল: '.Carbon::parse($data['period']['from'])->format('d-m-Y').' থেকে '.Carbon::parse($data['period']['to'])->format('d-m-Y')];
        } elseif (isset($data['as_of'])) {
            $before[] = ['তারিখ: '.Carbon::parse($data['as_of'])->format('d-m-Y')];
        }
        $before[] = ['তৈরি: '.now()->format('d-m-Y h:i A')];

        return Xlsx::download("report-{$report}-".now()->format('Y-m-d').'.xlsx', array_column($columns, 'label'), $rows, $before);
    }

    /** সেভ করা রিপোর্টে বাছাই করা কলামই (?columns=key,key) রাখা হয় */
    private function pick(array $data, Request $request): array
    {
        $data['all_columns'] = array_map(fn ($c) => ['key' => $c['key'], 'label' => $c['label']], $data['columns']);
        $keys = array_filter(array_map('trim', explode(',', (string) $request->query('columns'))));
        if ($keys) {
            $chosen = array_values(array_filter($data['columns'], fn ($c) => in_array($c['key'], $keys, true)));
            if ($chosen) {
                $data['columns'] = $chosen;
            }
        }

        return $data;
    }

    private function params(Request $request): array
    {
        $p = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'branch_id' => ['nullable', 'integer'],
            'zone_id' => ['nullable', 'integer'],
            'area_id' => ['nullable', 'integer'],
            'reseller_id' => ['nullable', 'integer'],
            'package_id' => ['nullable', 'integer'],
            'collector_id' => ['nullable', 'integer'],
            'method' => ['nullable', Rule::in(array_keys(ReportService::METHOD_LABELS))],
            'group_by' => ['nullable', 'in:day,month,collector,method,detail,category,assignee,area,source'],
            'type' => ['nullable', 'in:new,left'],
        ]);
        if (isset($p['from'], $p['to'])) {
            $from = Carbon::parse($p['from']);
            $to = Carbon::parse($p['to']);
            if ($to->lt($from)) {
                throw ValidationException::withMessages(['to' => 'শেষ তারিখ শুরুর তারিখের আগে হতে পারে না']);
            }
            if ($from->diffInDays($to) > self::MAX_DAYS) {
                throw ValidationException::withMessages(['to' => 'একবারে সর্বোচ্চ এক বছরের রিপোর্ট দেখা যায়']);
            }
        }

        return array_filter($p, fn ($v) => $v !== null && $v !== '');
    }

    private function cell(string $type, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($type) {
            'date' => Carbon::parse($value)->format('d-m-Y'),
            'status' => ReportService::STATUS_LABELS[$value] ?? $value,
            'method' => ReportService::METHOD_LABELS[$value] ?? $value,
            'priority' => ReportService::PRIORITY_LABELS[$value] ?? $value,
            'source' => ReportService::SOURCE_LABELS[$value] ?? $value,
            'sla' => ReportService::SLA_LABELS[$value] ?? $value,
            default => $value,
        };
    }
}
