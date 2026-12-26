<?php

namespace App\Modules\Hrm\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Gis\Support\InBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** কর্মচারী; লগিন (user) না থাকলেও হয়। salary_items = ভাতা ও নিয়মিত কাটা */
class Employee extends Model
{
    use Auditable, InBranch, SoftDeletes;

    /** এগুলো দেখতে payroll.view, বদলাতে payroll.manage লাগে */
    public const SALARY_FIELDS = ['basic_salary', 'salary_items', 'collection_percent', 'connection_bonus', 'bank_account'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['nid_number' => 'encrypted', 'bank_account' => 'encrypted', 'salary_items' => 'array', 'join_date' => 'date', 'left_date' => 'date',
            'basic_salary' => 'float', 'collection_percent' => 'float', 'connection_bonus' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function advances(): HasMany
    {
        return $this->hasMany(EmployeeAdvance::class);
    }
}
