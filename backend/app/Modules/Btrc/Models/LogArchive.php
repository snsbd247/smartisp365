<?php

namespace App\Modules\Btrc\Models;

use App\Modules\Btrc\Support\BtrcSettings;
use Illuminate\Database\Eloquent\Model;

/** এক দিনের এক ধরনের লগের ফাইল; hash দিয়ে আগেরটার সাথে বাঁধা */
class LogArchive extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = ['session', 'nat', 'syslog'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'copied_at' => 'datetime', 'verified_at' => 'datetime', 'deleted_at' => 'datetime'];
    }

    public function path(): string
    {
        return BtrcSettings::archivePath().'/'.$this->file;
    }

    public function chain(): string
    {
        return hash('sha256', "{$this->prev_hash}|{$this->type}|{$this->date->toDateString()}|{$this->sha256}");
    }
}
