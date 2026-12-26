<?php

namespace App\Modules\Cms\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** ওয়েবসাইটের পাতা (page) বা নোটিশ/ব্লগ (post); লেখা Markdown এ */
class CmsPage extends Model
{
    use Auditable;

    public const TYPES = ['page', 'post'];

    protected $guarded = [];

    protected $casts = ['in_menu' => 'boolean', 'published_at' => 'datetime'];

    /** সবাই দেখতে পায় এমন (আগামী তারিখ দেওয়া থাকলে সেই সময়ের পর) */
    public function scopeLive(Builder $query, string $type): void
    {
        $query->where('type', $type)->where('status', 'published')->where('published_at', '<=', now());
    }

    public function path(): string
    {
        return ($this->type === 'post' ? 'blog/' : 'page/').$this->slug;
    }
}
