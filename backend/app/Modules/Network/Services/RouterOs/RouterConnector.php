<?php

namespace App\Modules\Network\Services\RouterOs;

use App\Modules\Network\Models\Router;

/** রাউটারে সংযোগ খোলা — টেস্টে container এ নকলটা বসানো হয় */
class RouterConnector
{
    /** @throws RouterUnreachable */
    public function open(Router $router, int $timeout = 10): RouterClient
    {
        return new ApiClient($router->host, $router->api_port, $router->use_ssl, $router->username, (string) $router->password, $timeout);
    }
}
