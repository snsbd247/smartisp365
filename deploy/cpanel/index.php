<?php

// public_html/index.php (cPanel)। অ্যাপ থাকে ওয়েবের বাইরে: ~/smartisp/current → ~/smartisp/releases/<সময়>
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$base = realpath(__DIR__.'/../smartisp/current/backend');
if (! $base) {
    http_response_code(503);
    exit('Maintenance');
}
if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $base.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
