<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Support\Panel;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Customer\Models\Reseller;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/** Studio, Staff ও Reseller প্যানেলের ইউজার (database_schema.md §১) */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $guard_name = 'web';

    protected $fillable = [
        'branch_id', 'name', 'email', 'mobile', 'password', 'status', 'employee_id',
    ];

    protected $hidden = [
        'password', 'remember_token', 'two_factor_secret',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_enabled' => 'boolean',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function reseller(): HasOne
    {
        return $this->hasOne(Reseller::class);
    }

    /** ইউজারের রোল অনুযায়ী প্যানেল (studio / staff / reseller), না থাকলে null */
    public function panel(): ?string
    {
        $role = $this->roles->first();

        return $role?->panel ?? ($role ? (Panel::ROLES[$role->name] ?? null) : null);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    /** এই ইউজারের রোলে 2FA বাধ্যতামূলক কি না (config/auth.php → two_factor) */
    public function requiresTwoFactor(): bool
    {
        return config('auth.two_factor.mandatory')
            && $this->roles->pluck('name')->intersect(config('auth.two_factor.roles'))->isNotEmpty();
    }

    /** বাধ্যতামূলক অথচ এখনো চালু করেনি — তখন Studio তে শুধু 2FA সেটআপ করা যায় */
    public function needsTwoFactorSetup(): bool
    {
        return ! $this->two_factor_enabled && $this->requiresTwoFactor();
    }

    /** সব ব্রাঞ্চ ও এলাকার ইউজার; পুরো কোম্পানির জিনিস (API টোকেন, পেমেন্ট গেটওয়ে, SMS এর ফোন) শুধু এরা বদলাতে পারে */
    public function seesWholeCompany(): bool
    {
        return ! $this->branch_id && ! $this->locationScope();
    }

    /** branch_id null হলে সব ব্রাঞ্চ, না হলে শুধু নিজের ব্রাঞ্চ */
    public function seesBranch(?int $branchId): bool
    {
        return $this->branch_id === null || $this->branch_id === $branchId;
    }

    public function scopes(): HasMany
    {
        return $this->hasMany(UserScope::class);
    }

    /** @var array{zones: int[], areas: int[]}|false|null  null = এখনো পড়া হয়নি, false = সীমা নেই */
    private array|false|null $locationScope = null;

    /**
     * জোন/এলাকার সীমা (user_scopes): ['zones' => [...], 'areas' => [...সাব-এলাকাসহ]]; সীমা না থাকলে null।
     * এক রিকোয়েস্টে একবারই পড়া হয় (BranchScope বারবার ডাকে)।
     */
    public function locationScope(): ?array
    {
        if ($this->locationScope === null) {
            $rows = $this->scopes()->get(['scope_type', 'scope_id']);
            if ($rows->isEmpty()) {
                $this->locationScope = false;
            } else {
                $zones = $rows->where('scope_type', 'zone')->pluck('scope_id')->map(fn ($id) => (int) $id)->values()->all();
                $areas = $rows->where('scope_type', 'area')->pluck('scope_id')->map(fn ($id) => (int) $id)->values()->all();
                if ($areas) { // সাব-এলাকা (এক স্তর)
                    $areas = array_values(array_unique([...$areas, ...Area::whereIn('parent_id', $areas)->pluck('id')->all()]));
                }
                $this->locationScope = ['zones' => $zones, 'areas' => $areas];
            }
        }

        return $this->locationScope ?: null;
    }

    /** সীমা বদলালে আবার পড়ার জন্য */
    public function forgetLocationScope(): void
    {
        $this->locationScope = null;
    }

    /** এই জোন/এলাকার কাস্টমার এই ইউজারের সীমার ভেতরে কি না */
    public function allowsLocation(?int $zoneId, ?int $areaId): bool
    {
        $scope = $this->locationScope();

        return ! $scope || in_array($zoneId, $scope['zones'], true) || ($areaId && in_array($areaId, $scope['areas'], true));
    }
}
