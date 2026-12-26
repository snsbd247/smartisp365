<?php

namespace App\Modules\Integration\Http\Middleware;

use App\Modules\Integration\Models\ApiClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/** `Authorization: Bearer isp_…` যাচাই; api.client:<ability> */
class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $deny = fn (string $message, int $status) => response()->json(['success' => false, 'message' => $message], $status);
        $client = ApiClient::findByToken($request->bearerToken());
        if (! $client?->usable()) {
            return $deny('API টোকেন সঠিক নয় বা মেয়াদ শেষ', 401);
        }
        if ($client->allowed_ips && ! IpUtils::checkIp((string) $request->ip(), $client->allowed_ips)) {
            return $deny('এই IP থেকে টোকেনটি ব্যবহার করা যাবে না', 403);
        }
        if ($ability && ! in_array($ability, $client->abilities, true)) {
            return $deny("এই টোকেনে {$ability} অনুমতি নেই", 403);
        }
        // মিনিটে একবারের বেশি লেখা হয় না
        if (! $client->last_used_at || $client->last_used_at->lt(now()->subMinute()) || $client->last_used_ip !== $request->ip()) {
            ApiClient::withoutEvents(fn () => $client->newQuery()->whereKey($client->id)->toBase()->update(['last_used_at' => now(), 'last_used_ip' => $request->ip()]));
        }
        $request->attributes->set('api_client', $client);

        return $next($request);
    }
}
