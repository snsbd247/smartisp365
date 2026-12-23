<?php

namespace App\Modules\Support\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketCategory;
use App\Modules\Support\Services\TicketSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Studio → সেটিংস → টিকেট ও SLA: ধরন আর অগ্রাধিকার অনুযায়ী সময় (`settings.manage` এ বদলানো যায়) */
class TicketSettingsController extends Controller
{
    use ApiResponse;

    public function show(): JsonResponse
    {
        return $this->ok([
            'settings' => TicketSettings::all(),
            'categories' => TicketCategory::withCount('tickets')->orderBy('sort')->orderBy('id')->get(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sla_urgent' => ['required', 'integer', 'between:1,720'],
            'sla_high' => ['required', 'integer', 'between:1,720'],
            'sla_medium' => ['required', 'integer', 'between:1,720'],
            'sla_low' => ['required', 'integer', 'between:1,720'],
            'auto_close_days' => ['required', 'integer', 'between:0,30'],
        ]);
        $old = TicketSettings::all();
        $changed = array_filter($data, fn ($value, $key) => $value != $old[$key], ARRAY_FILTER_USE_BOTH);
        Setting::withoutEvents(function () use ($changed) {
            foreach ($changed as $key => $value) {
                Setting::put(TicketSettings::GROUP, $key, $value);
            }
        });
        if ($changed) {
            AuditLogger::log('settings_updated', null, array_intersect_key($old, $changed), $changed + ['group' => TicketSettings::GROUP]);
        }

        return $this->ok(TicketSettings::all(), 'টিকেটের নিয়ম সংরক্ষণ হয়েছে');
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $category = TicketCategory::create($this->validated($request) + ['sort' => (int) TicketCategory::max('sort') + 1]);

        return $this->ok($category, 'ধরন যোগ হয়েছে', [], 201);
    }

    public function updateCategory(Request $request, TicketCategory $category): JsonResponse
    {
        $category->update($this->validated($request, $category));

        return $this->ok($category, 'ধরন আপডেট হয়েছে');
    }

    public function destroyCategory(TicketCategory $category): JsonResponse
    {
        if (Ticket::withoutGlobalScopes()->where('category_id', $category->id)->exists()) {
            return $this->fail('এই ধরনের টিকেট আছে, মোছা যাবে না — বন্ধ করে দিন', 409);
        }
        $category->delete();

        return $this->ok(null, 'ধরন মুছে ফেলা হয়েছে');
    }

    private function validated(Request $request, ?TicketCategory $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('ticket_categories', 'name')->ignore($category?->id)],
            'priority' => ['required', Rule::in(Ticket::PRIORITIES)],
            'sla_hours' => ['nullable', 'integer', 'between:1,720'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
