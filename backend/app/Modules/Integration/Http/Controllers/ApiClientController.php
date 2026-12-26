<?php

namespace App\Modules\Integration\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Integration\Models\ApiClient;
use App\Modules\Integration\Support\ApiCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Studio → সেটিংস → API ও মেইল: টোকেন ও ডকুমেন্টেশন */
class ApiClientController extends Controller
{
    use ApiResponse;

    public function index(): JsonResponse
    {
        return $this->ok([
            'clients' => ApiClient::with('creator:id,name')->latest('id')->get()->map(fn (ApiClient $c) => $c->only(['id', 'name', 'token_hint', 'abilities', 'allowed_ips', 'is_active', 'last_used_ip']) + [
                'expires_on' => $c->expires_on?->toDateString(), 'usable' => $c->usable(), 'last_used_at' => $c->last_used_at?->toIso8601String(), 'creator' => $c->creator?->name,
            ]),
            'abilities' => ApiClient::ABILITIES,
            'base_url' => url('/api/v1/ext'),
            'docs' => ApiCatalog::ENDPOINTS,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->wholeCompany($request);
        $client = new ApiClient($this->data($request) + ['created_by' => $request->user()->id]);
        $token = $client->issueToken();
        $client->save();

        return $this->ok(['token' => $token], 'টোকেন তৈরি হয়েছে', status: 201);
    }

    public function update(Request $request, ApiClient $client): JsonResponse
    {
        $this->wholeCompany($request);
        $client->update($this->data($request));

        return $this->ok(null, 'সংরক্ষণ হয়েছে');
    }

    /** নতুন টোকেন; পুরনোটা সাথে সাথে বন্ধ */
    public function rotate(Request $request, ApiClient $client): JsonResponse
    {
        $this->wholeCompany($request);
        $token = $client->issueToken();
        $client->save();

        return $this->ok(['token' => $token], 'নতুন টোকেন তৈরি হয়েছে, আগেরটা আর চলবে না');
    }

    public function destroy(Request $request, ApiClient $client): JsonResponse
    {
        $this->wholeCompany($request);
        $client->delete();

        return $this->ok(null, 'টোকেন মুছে ফেলা হয়েছে');
    }

    /** টোকেন দিয়ে সব ব্রাঞ্চের তথ্য দেখা যায়, তাই ব্রাঞ্চ বা এলাকায় সীমিত ইউজার বানাতে পারে না */
    private function wholeCompany(Request $request): void
    {
        abort_if($request->user()->branch_id || $request->user()->locationScope(), 403);
    }

    private function data(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'abilities' => ['required', 'array', 'min:1'], 'abilities.*' => [Rule::in(ApiClient::ABILITIES)],
            'allowed_ips' => ['nullable', 'array', 'max:20'], 'allowed_ips.*' => ['string', 'regex:#^[0-9a-fA-F.:]+(/\d{1,3})?$#'],
            'expires_on' => ['nullable', 'date'], 'is_active' => ['boolean'],
        ], ['name.required' => 'নাম লিখুন', 'abilities.*' => 'অন্তত একটা অনুমতি বাছুন', 'allowed_ips.*' => 'IP ঠিকানা সঠিক নয়']);
    }
}
