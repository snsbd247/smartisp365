<?php

namespace Tests\Support;

use App\Modules\Network\Models\Router;
use App\Modules\Network\Services\RouterOs\RouterClient;
use App\Modules\Network\Services\RouterOs\RouterConnector;
use App\Modules\Network\Services\RouterOs\RouterException;
use App\Modules\Network\Services\RouterOs\RouterUnreachable;

/** মেমোরির নকল MikroTik: print/add/set/unset/remove আর কয়েকটা বিশেষ কমান্ড। host অনুযায়ী আলাদা রাউটার। */
class FakeRouter extends RouterConnector implements RouterClient
{
    /** @var array<string, array<string, list<array<string, string>>>> host => path => সারি */
    public array $data = [];

    /** @var list<array{0: string, 1: string, 2: array}> host, কমান্ড, attrs */
    public array $writes = [];

    public array $down = [];

    /** এই কমান্ডে !trap */
    public array $traps = [];

    private string $host = '';

    private int $next = 1;

    public function open(Router $router, int $timeout = 10): RouterClient
    {
        if (in_array($router->host, $this->down, true)) {
            throw new RouterUnreachable("রাউটারে সংযোগ হয়নি ({$router->host}:{$router->api_port})");
        }
        $client = clone $this;
        $client->host = $router->host;
        $client->data = &$this->data;
        $client->writes = &$this->writes;
        $client->next = &$this->next;
        $client->traps = &$this->traps;

        return $client;
    }

    public function close(): void {}

    public function put(string $host, string $path, array $row): void
    {
        $this->data[$host][$path][] = $row + ['.id' => '*'.dechex($this->next++)];
    }

    public function find(string $host, string $path, string $field, string $value): ?array
    {
        return collect($this->data[$host][$path] ?? [])->firstWhere($field, $value);
    }

    public function run(string $command, array $attrs = [], array $where = []): array
    {
        if (isset($this->traps[$command])) {
            throw new RouterException($this->traps[$command]);
        }
        $path = substr($command, 0, strrpos($command, '/'));
        $verb = substr($command, strrpos($command, '/') + 1);
        $attrs = array_map(fn ($v) => is_bool($v) ? ($v ? 'yes' : 'no') : (string) $v, array_filter($attrs, fn ($v) => $v !== null));
        $rows = &$this->data[$this->host][$path];
        $rows ??= [];
        if ($verb === 'print') {
            $found = array_values(array_filter($rows, fn ($r) => collect($where)->every(fn ($v, $k) => self::norm($r[$k] ?? '') === self::norm($v))));
            $only = isset($attrs['.proplist']) ? array_flip(explode(',', $attrs['.proplist'])) : null;

            return $only ? array_map(fn ($r) => array_intersect_key($r, $only), $found) : $found;
        }
        if ($verb === 'monitor-traffic') {
            return [['name' => $attrs['interface'], 'rx-bits-per-second' => '1500000', 'tx-bits-per-second' => '9000000']];
        }
        $this->writes[] = [$this->host, $command, $attrs];
        if ($verb === 'add') {
            $rows[] = array_map(self::norm(...), $attrs) + ['.id' => $id = '*'.dechex($this->next++), 'disabled' => 'false', 'dynamic' => 'false'];

            return [['ret' => $id]];
        }
        if (! isset($attrs['.id']) && $verb === 'set') { // একটাই জিনিস, যেমন /ip/traffic-flow
            $rows[0] = array_map(self::norm(...), $attrs) + ($rows[0] ?? []);

            return [];
        }
        foreach ($rows as $i => $row) {
            if ($row['.id'] === $attrs['.id']) {
                match ($verb) {
                    'set' => $rows[$i] = array_map(self::norm(...), array_diff_key($attrs, ['.id' => 1])) + $row,
                    'unset' => $rows[$i] = array_diff_key($row, [$attrs['value-name'] => 1]),
                    'make-static' => $rows[$i]['dynamic'] = 'false',
                    'remove' => array_splice($rows, $i, 1),
                };

                return [];
            }
        }
        throw new RouterException('no such item');
    }

    /** RouterOS print এ yes/no কে true/false দেখায় */
    private static function norm(string $v): string
    {
        return ['yes' => 'true', 'no' => 'false'][$v] ?? $v;
    }
}
