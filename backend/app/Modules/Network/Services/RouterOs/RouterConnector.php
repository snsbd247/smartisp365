<?php

namespace App\Modules\Network\Services\RouterOs;

use App\Modules\Demo\Support\Demo;
use App\Modules\Network\Models\Router;

/** রাউটারে সংযোগ খোলা — টেস্টে container এ নকলটা বসানো হয় */
class RouterConnector
{
    /** @throws RouterUnreachable */
    public function open(Router $router, int $timeout = 10): RouterClient
    {
        if (Demo::device($router->host)) {
            throw new RouterUnreachable('এটা ডেমো রাউটার, তাই আসল সংযোগ করা হয় না।');
        }

        if ($router->pulls()) {
            throw new RouterUnreachable('এই রাউটারে Public IP নেই, তাই সার্ভার সরাসরি ঢুকতে পারে না।');
        }

        return new ApiClient($router->host, $router->api_port, $router->use_ssl, $router->username, (string) $router->password, $timeout);
    }
}
