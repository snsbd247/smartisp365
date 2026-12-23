<?php

namespace App\Modules\Support\Models;

use App\Modules\Core\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** টিকেটের ধরন (database_schema.md §৯); sla_hours null = অগ্রাধিকারের সময় */
class TicketCategory extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sla_hours' => 'integer', 'sort' => 'integer'];
    }

    /** গোনার জন্য (সব ব্রাঞ্চের) */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'category_id')->withoutGlobalScopes();
    }
}
