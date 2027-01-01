<?php

namespace App\Modules\Network\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\HotspotPages;
use App\Modules\Network\Services\RouterPull;
use App\Modules\Network\Services\RouterSetup;
use App\Modules\Payment\Services\OnlinePaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** রাউটার নিজে যেগুলো চায়: নতুন কোড (গোপন key দিয়ে) ও লগিন পেজের ফাইল */
class RouterPullController extends Controller
{
    public function pull(Request $request, RouterPull $pull): Response
    {
        $key = $request->input('key');
        $router = is_string($key) && $key !== ''
            ? Router::withoutGlobalScopes()->withoutTrashed()->where('pull_hash', hash('sha256', $key))->where('link', 'pull')->where('is_active', true)->first() : null;
        if (! $router) {
            return $this->text('', 403);
        }

        return $this->text($pull->handle($router, $request->only(['ack', 'on', 'more', 'u', 'v', 'b', 'up', 'n', 'sn', 'c', 'mf', 'mt', 'if'])));
    }

    /** Studio থেকে বানানো কমান্ড ফাইল, অল্প সময়ের গোপন লিংকে */
    public function setup(string $token): Response
    {
        $text = RouterSetup::byToken($token);

        return $text === null ? $this->text('', 404) : $this->text($text);
    }

    /** লগিন পেজের ফাইল: WiFi তে যুক্ত সবাই এগুলো দেখে, তাই লগিন লাগে না */
    public function file(Request $request, int $router, string $file): Response
    {
        $files = HotspotPages::files(Router::withoutGlobalScopes()->withoutTrashed()->findOrFail($router), OnlinePaymentService::safeBase(null, $request));
        abort_unless(isset($files[$file]), 404);

        return response($files[$file])->withHeaders(['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function text(string $body, int $status = 200): Response
    {
        return response($body, $status)->withHeaders(['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
