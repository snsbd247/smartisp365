<?php

namespace App\Modules\Integration\Support;

/** Studio তে দেখানো API ডকুমেন্টেশন; রাউট বদলালে এখানেও বদলাতে হবে (ApiClientTest মিলিয়ে দেখে) */
final class ApiCatalog
{
    public const ENDPOINTS = [
        ['method' => 'GET', 'path' => '/me', 'ability' => null, 'key' => 'me', 'params' => []],
        ['method' => 'GET', 'path' => '/packages', 'ability' => 'packages.read', 'key' => 'packages', 'params' => []],
        ['method' => 'GET', 'path' => '/customers', 'ability' => 'customers.read', 'key' => 'customers', 'params' => ['search', 'status', 'updated_since', 'page', 'per_page']],
        ['method' => 'GET', 'path' => '/customers/{code}', 'ability' => 'customers.read', 'key' => 'customer', 'params' => []],
        ['method' => 'GET', 'path' => '/customers/{code}/invoices', 'ability' => 'billing.read', 'key' => 'invoices', 'params' => ['page', 'per_page']],
        ['method' => 'GET', 'path' => '/payments', 'ability' => 'billing.read', 'key' => 'payments', 'params' => ['from', 'to', 'page', 'per_page']],
        ['method' => 'POST', 'path' => '/connection-requests', 'ability' => 'requests.create', 'key' => 'request', 'params' => ['name*', 'mobile*', 'address*', 'package_id', 'note']],
    ];
}
