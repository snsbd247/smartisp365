<?php

namespace App\Modules\Package\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Package\Models\Package;
use App\Modules\Package\Support\UpsellSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Studio → প্যাকেজ */
class PackageController extends Controller
{
    use ApiResponse;

    /** সংখ্যায় কম, তাই পেজিনেশন নেই */
    public function index(): JsonResponse
    {
        return $this->ok(Package::withCount(['services' => fn ($q) => $q->withoutGlobalScopes()->whereNull('deleted_at')])
            ->orderBy('connection_type')->orderBy('price')->get());
    }

    public function store(Request $request): JsonResponse
    {
        return $this->ok(Package::create($this->data($request)), 'প্যাকেজ যোগ হয়েছে', [], 201);
    }

    /** দাম বদলালে পরের বিল থেকে কার্যকর; আগের বিল বদলায় না */
    public function update(Request $request, Package $package): JsonResponse
    {
        $data = $this->data($request, $package);
        if ($package->services()->withoutGlobalScopes()->whereNull('deleted_at')->exists()
            && ($data['connection_type'] !== $package->connection_type || ($data['validity_unit'] === 'hour') !== ($package->validity_unit === 'hour'))) {
            return $this->fail('এই প্যাকেজে কাস্টমার আছে, তাই কানেকশনের ধরন বদলানো যাবে না। নতুন প্যাকেজ বানান।', 409);
        }
        $package->update($data);

        return $this->ok($package, 'প্যাকেজ আপডেট হয়েছে');
    }

    public function destroy(Package $package): JsonResponse
    {
        if ($package->services()->withoutGlobalScopes()->whereNull('deleted_at')->exists()) {
            return $this->fail('এই প্যাকেজে কাস্টমার আছে, তাই মোছা যাবে না। দরকার হলে নিষ্ক্রিয় করুন।', 409);
        }
        $package->delete();

        return $this->ok(null, 'প্যাকেজ মুছে ফেলা হয়েছে');
    }

    /** পোর্টালে প্যাকেজ আপগ্রেডের অফার — সেটিংস */
    public function upsell(): JsonResponse
    {
        return $this->ok(UpsellSettings::all());
    }

    public function updateUpsell(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'min_months' => ['required', 'integer', 'between:0,60'],
            'max_offers' => ['required', 'integer', 'between:1,5'],
            'allow_due' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $data['note'] = trim((string) ($data['note'] ?? ''));
        $old = UpsellSettings::all();
        $changed = array_filter($data, fn ($value, $key) => $value != $old[$key], ARRAY_FILTER_USE_BOTH);
        Setting::withoutEvents(function () use ($changed) {
            foreach ($changed as $key => $value) {
                Setting::put(UpsellSettings::GROUP, $key, $value);
            }
        });
        if ($changed) {
            AuditLogger::log('settings_updated', null, array_intersect_key($old, $changed), $changed + ['group' => UpsellSettings::GROUP]);
        }

        return $this->ok(UpsellSettings::all(), 'আপগ্রেড অফারের সেটিংস সংরক্ষণ হয়েছে');
    }

    private function data(Request $request, ?Package $package = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('packages')->whereNull('deleted_at')->ignore($package)],
            'connection_type' => ['required', Rule::in(Package::TYPES)],
            'download_kbps' => ['required', 'integer', 'min:64', 'max:100000000'],
            'upload_kbps' => ['required', 'integer', 'min:64', 'max:100000000'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'validity' => ['required', 'integer', 'min:1', 'max:366'],
            'validity_unit' => ['required', 'in:month,day,hour',
                Rule::when($request->input('connection_type') !== 'hotspot', 'not_in:hour')],
            'data_limit_mb' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'mikrotik_profile' => ['nullable', 'string', 'max:100'],
            'radius_group' => ['nullable', 'string', 'max:100'],
            'is_public' => ['sometimes', 'boolean'], 'is_popular' => ['sometimes', 'boolean'], 'show_on_home' => ['sometimes', 'boolean'],
            'features' => ['nullable', 'array', 'max:10'], 'features.*' => ['required', 'string', 'max:100'],
            'status' => ['sometimes', 'in:active,inactive'],
        ], ['validity_unit.not_in' => 'ঘণ্টার মেয়াদ শুধু Hotspot প্যাকেজে দেওয়া যায়']);
    }
}
