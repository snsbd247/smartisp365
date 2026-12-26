<?php

namespace App\Modules\Core\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** architecture.md §৫ রেসপন্স ফরম্যাট: { success, data, meta, message } */
trait ApiResponse
{
    protected function ok(mixed $data = null, string $message = '', array $meta = [], int $status = 200): JsonResponse
    {
        $body = ['success' => true, 'data' => $data, 'message' => $message];
        if ($meta) {
            $body['meta'] = $meta;
        }

        return response()->json($body, $status);
    }

    protected function fail(string $message, int $status = 422, array $errors = []): JsonResponse
    {
        $body = ['success' => false, 'message' => $message];
        if ($errors) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $status);
    }

    /** ->through() দিয়ে সাজানো পেজিনেটেড তালিকা */
    protected function paged(LengthAwarePaginator $page): JsonResponse
    {
        return $this->ok($page->items(), '', ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]);
    }

    /** পেজিনেটেড তালিকা; $resource = JsonResource ক্লাস */
    protected function paginated(LengthAwarePaginator $page, string $resource): JsonResponse
    {
        return $this->ok($resource::collection($page->items()), '', [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    /** ?per_page= (১–১০০, ডিফল্ট ২৫) */
    protected function perPage(Request $request): int
    {
        return min(100, max(1, $request->integer('per_page', 25)));
    }
}
