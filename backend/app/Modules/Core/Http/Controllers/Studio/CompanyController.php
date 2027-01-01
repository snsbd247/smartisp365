<?php

namespace App\Modules\Core\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** কোম্পানির তথ্য (settings.group = company) — ওয়েবসাইট, লগিন পেজ, পরে ইনভয়েস ও রসিদে ব্যবহার হবে */
class CompanyController extends Controller
{
    use ApiResponse;

    private const GROUP = 'company';

    private const FIELDS = [
        'name' => ['required', 'string', 'max:100'],
        'tagline' => ['nullable', 'string', 'max:200'],
        'phone' => ['nullable', 'string', 'max:20'],
        'hotline' => ['nullable', 'string', 'max:20'],
        'email' => ['nullable', 'email', 'max:150'],
        'address' => ['nullable', 'string', 'max:500'],
        'website_url' => ['nullable', 'url:http,https', 'max:200'],
        'facebook_url' => ['nullable', 'url:http,https', 'max:200'],
        'whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\- ]+$/'],
        'btrc_license' => ['nullable', 'string', 'max:100'],
        'bin' => ['nullable', 'string', 'max:50'],
        'print_footer' => ['nullable', 'string', 'max:500'], // সব প্রিন্টের নিচের লেখা, প্রতি লাইনে একটা
        'form_terms' => ['nullable', 'string', 'max:5000'], // কাস্টমার ফর্মের শর্তাবলি, প্রতি লাইনে একটা
    ];

    /** লগিন ছাড়াই দেখা যাবে এমন ফিল্ড */
    private const PUBLIC_FIELDS = ['name', 'tagline', 'phone', 'hotline', 'email', 'address', 'website_url', 'facebook_url', 'whatsapp', 'print_footer'];

    public function show(): JsonResponse
    {
        return $this->ok($this->data(array_keys(self::FIELDS)));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(self::FIELDS);
        $current = Arr::only(Setting::group(self::GROUP), array_keys(self::FIELDS));
        $changed = array_filter($data, fn ($value, $key) => $value !== ($current[$key] ?? null), ARRAY_FILTER_USE_BOTH);

        if ($changed) {
            $this->save($changed, array_intersect_key($current, $changed));
        }

        return $this->ok($this->data(array_keys(self::FIELDS)), 'কোম্পানির তথ্য সংরক্ষণ হয়েছে');
    }

    public function storeLogo(Request $request): JsonResponse
    {
        // SVG নয় — ভেতরে script থাকতে পারে
        $request->validate(['logo' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024']]);

        $old = Setting::get(self::GROUP, 'logo_path');
        $path = $request->file('logo')->store('company', 'local');
        $this->save(['logo_path' => $path], ['logo_path' => $old]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return $this->ok($this->data(array_keys(self::FIELDS)), 'লোগো সংরক্ষণ হয়েছে');
    }

    public function destroyLogo(): JsonResponse
    {
        if ($old = Setting::get(self::GROUP, 'logo_path')) {
            $this->save(['logo_path' => null], ['logo_path' => $old]);
            Storage::disk('local')->delete($old);
        }

        return $this->ok($this->data(array_keys(self::FIELDS)), 'লোগো মুছে ফেলা হয়েছে');
    }

    /** কাস্টমার ফর্ম প্রিন্টের জন্য (customers.view): কোম্পানির তথ্য + শর্তাবলি */
    public function customerForm(): JsonResponse
    {
        return $this->ok($this->data(array_keys(self::FIELDS)));
    }

    public function publicShow(): JsonResponse
    {
        return $this->ok($this->data(self::PUBLIC_FIELDS));
    }

    public function publicLogo(): Response
    {
        $path = Setting::get(self::GROUP, 'logo_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'public, max-age=31536000', // নতুন লোগোতে ?v= বদলে যায়
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param  list<string>  $fields */
    private function data(array $fields): array
    {
        $values = Setting::group(self::GROUP);
        $logo = $values['logo_path'] ?? null;

        return array_merge(
            array_fill_keys($fields, null),
            Arr::only($values, $fields),
            ['logo_version' => $logo ? substr(md5($logo), 0, 10) : null],
        );
    }

    /** সব পরিবর্তন মিলে একটাই অডিট এন্ট্রি */
    private function save(array $changed, array $old): void
    {
        Setting::withoutEvents(function () use ($changed) {
            foreach ($changed as $key => $value) {
                Setting::put(self::GROUP, $key, $value);
            }
        });
        AuditLogger::log('settings_updated', null, ['group' => self::GROUP] + $old, ['group' => self::GROUP] + $changed);
    }
}
