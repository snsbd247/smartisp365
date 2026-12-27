<?php

use App\Modules\Btrc\Http\Middleware\EnsureLogAccess;
use App\Modules\Core\Http\Middleware\EnsurePanel;
use App\Modules\Core\Http\Middleware\Localize;
use App\Modules\Integration\Http\Middleware\AuthenticateApiClient;
use App\Modules\Monitoring\Support\DatabaseWatch;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Env;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// Windows এর Apache এক প্রসেসে অনেক অনুরোধ চালায়; putenv সবার মধ্যে ভাগ হয়ে যায়,
// তাই চাপের সময় একটা অনুরোধ অন্যটার .env মান হারিয়ে ৫০০ দিত।
if (PHP_SAPI === 'apache2handler') {
    Env::disablePutenv();
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1', // architecture.md §৫
    )
    ->withCommands([__DIR__.'/../app/Modules/Core/Console', __DIR__.'/../app/Modules/Backup/Console', __DIR__.'/../app/Modules/Monitoring/Console', __DIR__.'/../app/Modules/Billing/Console', __DIR__.'/../app/Modules/Support/Console', __DIR__.'/../app/Modules/Notification/Console', __DIR__.'/../app/Modules/Payment/Console', __DIR__.'/../app/Modules/Accounts/Console', __DIR__.'/../app/Modules/Network/Console', __DIR__.'/../app/Modules/Olt/Console', __DIR__.'/../app/Modules/Btrc/Console', __DIR__.'/../app/Modules/Demo/Console'])
    ->withMiddleware(function (Middleware $middleware): void {
        // SPA (একই ডোমেইন) → Sanctum session cookie auth; SANCTUM_STATEFUL_DOMAINS দেখুন
        $middleware->statefulApi();

        // ব্রাউজারের বেছে নেওয়া ভাষা (X-Lang); সবার বাইরে, তাই এরর বার্তাও অনুবাদ হয়
        $middleware->prependToGroup('api', Localize::class);

        $middleware->alias([
            'panel' => EnsurePanel::class,
            'api.client' => AuthenticateApiClient::class,
            'btrc' => EnsureLogAccess::class,
        ]);

        // আগে লগিন/প্যানেল যাচাই, তারপর route model binding — না হলে লগিন ছাড়াই 404/401 দেখে id আছে কি না বোঝা যেত
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsurePanel::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (PDOException $e) {
            app(DatabaseWatch::class)->inspect($e);
        });

        // API এরর সবসময় { success: false, message, errors? } ফরম্যাটে (architecture.md §৫)
        $isApi = fn (Request $request) => $request->is('api/*');

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                $errors = $e->errors();
                $first = collect($errors)->flatten()->first() ?? 'তথ্য সঠিক নয়';

                return response()->json(['success' => false, 'message' => $first, 'errors' => $errors], $e->status);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json(['success' => false, 'message' => 'লগিন প্রয়োজন'], 401);
            }
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                $status = $e->getStatusCode();
                $message = match ($status) {
                    403 => 'অনুমতি নেই',
                    404 => 'পাওয়া যায়নি',
                    419 => 'সেশন শেষ হয়ে গেছে, পেজটি রিফ্রেশ করুন',
                    429 => 'অনেকবার চেষ্টা করা হয়েছে, কিছুক্ষণ পর আবার চেষ্টা করুন',
                    default => $e->getMessage() ?: 'অনুরোধটি সম্পন্ন করা যায়নি',
                };

                return response()->json(['success' => false, 'message' => $message], $status, $e->getHeaders());
            }
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            // HttpResponseException (যেমন rate limit এর 429) নিজের response নিয়ে আসে — সেটা বদলাবো না
            if ($e instanceof HttpResponseException) {
                return $e->getResponse();
            }
            if ($isApi($request) && ! config('app.debug')) {
                return response()->json(['success' => false, 'message' => 'সার্ভারে সমস্যা হয়েছে, পরে আবার চেষ্টা করুন'], 500);
            }
        });
    })->create();
