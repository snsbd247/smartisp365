<?php

namespace App\Modules\Backup\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** database_schema.md §২ */
class Backup extends Model
{
    public const DATABASE = 'database';
    public const FILES = 'files';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_full' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'remote_deleted_at' => 'datetime',
            'local_deleted_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function scopeSuccessful(Builder $query): void
    {
        $query->where('status', 'success');
    }

    /** লোকাল কপির পূর্ণ পাথ; মুছে গেলে বা ফাইল না থাকলে null */
    public function localFile(): ?string
    {
        if (! $this->local_path || $this->local_deleted_at) {
            return null;
        }
        $path = config('backup.path').'/'.$this->local_path;

        return is_file($path) ? $path : null;
    }

    public function onDrive(): bool
    {
        return $this->drive_path !== null && $this->remote_deleted_at === null;
    }
}
