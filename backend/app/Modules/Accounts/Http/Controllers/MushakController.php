<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Services\MushakReports;
use App\Modules\Accounts\Services\MushakReturn;
use App\Modules\Accounts\Support\Mushak;
use App\Modules\Core\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Studio → অ্যাকাউন্টস → মূসক: ৬.২ বিক্রয়, ৬.১ ক্রয় ও ৯.১ দাখিলপত্রের ছক (মাসভিত্তিক) */
class MushakController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly MushakReports $reports, private readonly MushakReturn $form) {}

    public function sales(Request $request): JsonResponse
    {
        return $this->report($request, 'sales');
    }

    public function purchases(Request $request): JsonResponse
    {
        return $this->report($request, 'purchases');
    }

    public function return(Request $request): JsonResponse
    {
        if (! Mushak::enabled()) {
            return $this->fail(Mushak::NEEDS_BIN, 409);
        }

        return $this->ok($this->form->build($this->month($request)));
    }

    private function report(Request $request, string $method): JsonResponse
    {
        if (! Mushak::enabled()) {
            return $this->fail(Mushak::NEEDS_BIN, 409);
        }

        return $this->ok($this->reports->{$method}($this->month($request)));
    }

    private function month(Request $request): string
    {
        return $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m');
    }
}
