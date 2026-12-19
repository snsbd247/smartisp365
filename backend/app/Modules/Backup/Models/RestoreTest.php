<?php

namespace App\Modules\Backup\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestoreTest extends Model
{
    public $timestamps = false;

    protected $table = 'backup_restore_tests';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tested_at' => 'datetime'];
    }

    public function backup(): BelongsTo
    {
        return $this->belongsTo(Backup::class);
    }
}
