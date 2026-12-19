<?php

namespace App\Modules\Customer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Customer\Services\CustomerImporter;
use App\Modules\Customer\Services\CustomerQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** কাস্টমারের Excel: নমুনা, import, export */
class CustomerFileController extends Controller
{
    use ApiResponse;

    public function template(): BinaryFileResponse
    {
        return $this->xlsx('customer-import-sample.xlsx', CustomerImporter::COLUMNS, [[
            'C-1001', 'রহিম উদ্দিন', 'করিম উদ্দিন', '01711111111', '', '1234567890', 'বাড়ি ১২, রোড ৫', 'HQ', 'উত্তরা', 'সেক্টর ১০', 'Home 20 Mbps',
            'rahim', 'secret', '', '', '', '', '', '2024-01-15', now()->addDays(10)->format('Y-m-d'), '500', 'active', '',
        ]]);
    }

    public function import(Request $request, CustomerImporter $importer): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'max:20480'],
            'commit' => ['required', 'boolean'],
        ], ['file.extensions' => 'xlsx বা csv ফাইল দিন']);
        set_time_limit(1800); // ৭০০০ সারিতে কয়েক মিনিট লাগতে পারে
        $file = $data['file'];
        $result = $importer->run($file->getRealPath(), strtolower($file->getClientOriginalExtension()), (bool) $data['commit'], $request->user()->branch_id);

        return $this->ok($result, $data['commit'] ? "{$result['imported']} জন কাস্টমার যোগ হয়েছে" : '');
    }

    public function export(Request $request, CustomerQuery $query): BinaryFileResponse
    {
        set_time_limit(600);
        $builder = $query->build($request)->with(['branch', 'zone', 'area', 'services.package']);
        AuditLogger::log('customers_exported', null, [], ['count' => (clone $builder)->count()]);
        $rows = (function () use ($builder) {
            foreach ($builder->lazy(500) as $c) {
                $service = $c->services->first();
                yield [
                    $c->code, $c->name, $c->mobile, $c->address, $c->branch?->name, $c->zone?->name, $c->area?->name, $c->status, $c->balance,
                    $service?->package->name, $service?->username, $service?->ip_address, $service?->expiry_at?->format('Y-m-d'),
                ];
            }
        })();

        return $this->xlsx('customers-'.now()->format('Y-m-d').'.xlsx',
            ['code', 'name', 'mobile', 'address', 'branch', 'zone', 'area', 'status', 'balance', 'package', 'username', 'ip_address', 'expiry_date'], $rows);
    }

    private function xlsx(string $name, array $header, iterable $rows): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($header, (new Style)->setFontBold()));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return response()->download($path, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store'])
            ->deleteFileAfterSend();
    }
}
