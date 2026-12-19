<?php

namespace App\Modules\Core\Support;

use Illuminate\Http\JsonResponse;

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
}
