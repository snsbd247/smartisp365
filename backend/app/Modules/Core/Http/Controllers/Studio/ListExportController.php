<?php

namespace App\Modules\Core\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\Xlsx;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * যেকোনো তালিকার Excel (Studio ও রিসেলার)। সারিগুলো ব্রাউজারে যা দেখা যাচ্ছিল তা থেকেই আসে,
 * তাই ইউজার যা দেখতে পারে না তা এখান দিয়ে বের হওয়ার উপায় নেই। কে কোন তালিকা নামালেন তা অডিট লগে থাকে।
 */
class ListExportController extends Controller
{
    private const MAX_ROWS = 5000;

    public function __invoke(Request $request): BinaryFileResponse
    {
        $data = $request->validate(['title' => ['nullable', 'string', 'max:150'], 'header' => ['required', 'array', 'max:60'], 'header.*' => ['nullable', 'string', 'max:200'],
            'rows' => ['required', 'array', 'max:'.self::MAX_ROWS]]);
        $width = count($data['header']);
        // সারির প্রতিটা ঘর আলাদা নিয়মে যাচাই করলে বড় তালিকায় মিনিট লেগে যায়
        $clean = fn ($v) => is_int($v) || is_float($v) ? $v : (is_string($v) ? mb_substr($v, 0, 5000) : '');
        $rows = array_map(fn ($row) => array_map($clean, array_slice(array_values(is_array($row) ? $row : []), 0, $width)), $data['rows']);
        $title = trim($data['title'] ?? '') ?: 'তালিকা';
        AuditLogger::log('list_exported', null, [], ['name' => $title, 'rows' => count($rows)]);

        return Xlsx::download('list-'.now()->format('Y-m-d-His').'.xlsx', array_map(strval(...), $data['header']), $rows, [[$title], [now()->format('d-m-Y h:i A')], []]);
    }
}
