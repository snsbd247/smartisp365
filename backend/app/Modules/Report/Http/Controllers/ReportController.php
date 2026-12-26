<?php

namespace App\Modules\Report\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Core\Support\Xlsx;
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
        $data = $this->reports->build($report, $this->params($request), $request->user());
        $data['total_rows'] = count($data['rows']);
        $data['truncated'] = $data['total_rows'] > self::SCREEN_ROWS;
        $data['rows'] = array_slice($data['rows'], 0, self::SCREEN_ROWS);

        return $this->ok($data);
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
        $data = $this->reports->build($report, $params, $request->user());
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
