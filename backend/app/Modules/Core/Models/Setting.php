<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/** settings (group + key → value json); is_encrypted হলে value এনক্রিপ্টেড স্ট্রিং */
class Setting extends Model
{
    use Auditable;

    protected $fillable = ['group', 'key', 'value', 'is_encrypted'];

    protected function casts(): array
    {
        return ['value' => 'array', 'is_encrypted' => 'boolean'];
    }

    private const CACHE_KEY = 'settings.raw';

    public static function get(string $group, string $key, mixed $default = null): mixed
    {
        return static::group($group)[$key] ?? $default;
    }

    /**
     * একটা গ্রুপের সব সেটিং [key => value]।
     * Cache এ এনক্রিপ্টেড মান এনক্রিপ্টেড অবস্থাতেই থাকে, পড়ার সময় খোলা হয়।
     */
    public static function group(string $group): array
    {
        $all = Cache::rememberForever(self::CACHE_KEY, fn () => static::all()
            ->groupBy('group')
            ->map(fn ($rows) => $rows->mapWithKeys(fn (Setting $s) => [$s->key => [$s->value, $s->is_encrypted]])->all())
            ->all());

        return array_map(fn (array $row) => self::decode($row[0], $row[1]), $all[$group] ?? []);
    }

    public static function put(string $group, string $key, mixed $value, bool $encrypted = false): void
    {
        static::updateOrCreate(
            ['group' => $group, 'key' => $key],
            ['value' => $encrypted && $value !== null ? Crypt::encryptString(json_encode($value)) : $value, 'is_encrypted' => $encrypted],
        );
        Cache::forget(self::CACHE_KEY);
    }

    private static function decode(mixed $value, bool $encrypted): mixed
    {
        if ($encrypted && is_string($value)) {
            return json_decode(Crypt::decryptString($value), true);
        }

        return $value;
    }
}
