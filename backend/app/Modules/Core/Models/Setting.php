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

    public static function get(string $group, string $key, mixed $default = null): mixed
    {
        $all = Cache::rememberForever('settings.all', fn () => static::all()
            ->mapWithKeys(fn (Setting $s) => ["{$s->group}.{$s->key}" => $s->decoded()])
            ->all());

        return $all["{$group}.{$key}"] ?? $default;
    }

    public static function put(string $group, string $key, mixed $value, bool $encrypted = false): void
    {
        static::updateOrCreate(
            ['group' => $group, 'key' => $key],
            ['value' => $encrypted && $value !== null ? Crypt::encryptString(json_encode($value)) : $value, 'is_encrypted' => $encrypted],
        );
        Cache::forget('settings.all');
    }

    public function decoded(): mixed
    {
        if ($this->is_encrypted && is_string($this->value)) {
            return json_decode(Crypt::decryptString($this->value), true);
        }

        return $this->value;
    }
}
