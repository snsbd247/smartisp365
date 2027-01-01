<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\ApiResponse;
use App\Modules\Notification\Models\CustomerAppDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** কাস্টমার অ্যাপের ডিভাইস রেজিস্টার ও মোছা (push notification এর জন্য) */
class CustomerDeviceController extends Controller
{
    use ApiResponse;

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255', 'regex:/^Expo(nent)?PushToken\[[^\[\]]+\]$/'],
            'platform' => ['nullable', 'string', 'max:16'],
            'app_version' => ['nullable', 'string', 'max:32'],
        ], ['token.required' => 'ডিভাইসের টোকেন দিন', 'token.regex' => 'ডিভাইসের টোকেন সঠিক নয়']);

        // একই ফোনে অন্য কাস্টমার লগিন করলে token টা তার নামে চলে যায়
        CustomerAppDevice::updateOrCreate(['token' => $data['token']], [
            'customer_id' => $request->user()->id,
            'platform' => $data['platform'] ?? 'android',
            'app_version' => $data['app_version'] ?? null,
            'last_seen_at' => now(),
        ]);

        return $this->ok(null, 'ডিভাইস যোগ হয়েছে');
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255']], ['token.required' => 'ডিভাইসের টোকেন দিন']);
        CustomerAppDevice::where('customer_id', $request->user()->id)->where('token', $data['token'])->delete();

        return $this->ok(null, 'ডিভাইস মুছে ফেলা হয়েছে');
    }
}
