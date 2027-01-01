<?php

namespace App\Modules\Customer\Models;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Core\Models\Area;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Zone;
use App\Modules\Core\Support\BranchScope;
use App\Modules\Core\Traits\Auditable;
use App\Modules\Customer\Support\Rules;
use App\Modules\Notification\Models\CustomerAppDevice;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * কাস্টমার (database_schema.md §৩)। কাস্টমার পোর্টালে (`/login`) guard `customer` দিয়ে লগিন করে;
 * পাসওয়ার্ড থাকে `portal_password` কলামে; null হলে পাসওয়ার্ড = মোবাইল নম্বর (CustomerLogin)।
 */
class Customer extends Authenticatable
{
    use Auditable, HasApiTokens, SoftDeletes;

    protected $fillable = [
        'code', 'branch_id', 'zone_id', 'area_id', 'reseller_id', 'name', 'father_name', 'mobile',
        'alt_mobile', 'email', 'nid_number', 'nid_hash', 'dob', 'address', 'lat', 'lng', 'kyc_status',
        'status', 'connection_date', 'left_at', 'referrer', 'portal_password', 'portal_enabled', 'notes',
    ];

    protected $hidden = ['portal_password', 'remember_token', 'nid_number', 'nid_hash'];

    protected static function booted(): void
    {
        static::addGlobalScope(new BranchScope);

        // পাসওয়ার্ড বদলালে (নিজে বা অফিস) অ্যাপের সব টোকেন বাতিল, পোর্টাল বন্ধ হলেও
        static::updated(function (Customer $customer) {
            if ($customer->wasChanged('portal_password') || ($customer->wasChanged('portal_enabled') && ! $customer->portal_enabled)) {
                $customer->tokens()->delete();
                // ফোনে আর push যাবে না — নতুন লগিনে অ্যাপ আবার টোকেন বসাবে
                CustomerAppDevice::where('customer_id', $customer->id)->delete();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'portal_password' => 'hashed',
            'portal_enabled' => 'boolean',
            'portal_last_login_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'nid_number' => 'encrypted',
            'dob' => 'date',
            'connection_date' => 'date',
            'left_at' => 'date',
            'lat' => 'float',
            'lng' => 'float',
            'balance' => 'float',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'portal_password';
    }

    public function getAuthPassword(): ?string
    {
        return $this->portal_password;
    }

    public const SESSION_KEY = 'portal_mark';

    /** এখনকার পাসওয়ার্ডের চিহ্ন; সেশনেরটার সাথে না মিললে লগিন শেষ (EnsurePanel) */
    public function sessionMark(): string
    {
        return hash_hmac('sha256', (string) $this->portal_password, (string) config('app.key'));
    }

    /** null = আবার মোবাইল নম্বর। "মনে রাখুন" এর পুরনো কুকিও আর চলে না। */
    public function setPortalPassword(?string $password): static
    {
        return $this->forceFill(['portal_password' => $password, 'remember_token' => Str::random(60)]);
    }

    /** নিজে পাসওয়ার্ড না দিয়ে থাকলে মোবাইল নম্বরটাই পাসওয়ার্ড */
    public function portalPasswordIs(string $password): bool
    {
        return $this->portal_password !== null
            ? Hash::check($password, $this->portal_password)
            : $this->mobile && hash_equals((string) Rules::mobile($this->mobile), (string) Rules::mobile($password));
    }

    /** সার্চের জন্য NID এর চিহ্ন। শুধু sha256 হলে সব সম্ভাব্য নম্বর ট্রাই করে বের করা যেত, তাই APP_KEY সহ। */
    public static function nidHash(string $nid): string
    {
        return hash_hmac('sha256', $nid, config('app.key'));
    }

    public function setNid(?string $nid): void
    {
        $this->nid_number = $nid ?: null;
        $this->nid_hash = $nid ? self::nidHash($nid) : null;
    }

    public function services(): HasMany
    {
        return $this->hasMany(CustomerService::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CustomerDocument::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    /**
     * পোর্টালে থাকা যাবে কি না (ছেড়ে যাওয়া কাস্টমার বা বন্ধ করা পোর্টাল নয়)।
     * পাসওয়ার্ড লাগে শুধু পাসওয়ার্ড দিয়ে লগিনে; মোবাইলের কোড (OTP) দিয়েও ঢোকা যায় (ধাপ ৪)।
     */
    /** মাসিক কাস্টমারের গোনা ও রিপোর্টে যারা পড়ে না: ছেড়ে যাওয়া, আর শুধু অনলাইনে WiFi কোড কেনা (Hotspot) */
    public const NOT_MONTHLY = ['left', 'hotspot'];

    public function canUsePortal(): bool
    {
        return $this->portal_enabled && $this->status !== 'left';
    }
}
