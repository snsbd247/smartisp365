<?php

namespace App\Modules\Portal\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

/** পোর্টালে দেখানো মুভি/FTP/লাইভ টিভি সার্ভারের লিংক */
class MediaServer extends Model
{
    use Auditable;

    public const TYPES = ['movie', 'ftp', 'live_tv', 'other'];

    protected $fillable = ['name', 'url', 'type', 'note', 'sort', 'is_active', 'on_website'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'on_website' => 'boolean'];
    }
}
