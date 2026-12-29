<?php

namespace App\Models;

use App\Enums\TenantPlan;
use App\Enums\TenantStatus;
use App\Enums\UserStatus;
use App\Models\Concern\HasPublicUlid;
use App\Support\SiteHost;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasPublicUlid, SoftDeletes;

    public const TRIAL_DAYS = 30;

    protected $attributes = ['timezone' => 'Asia/Makassar', 'status' => 'pending_activation', 'plan' => 'starter', 'is_trial' => true];

    protected $fillable = [
        'name',
        'slug',
        'theme_config',
        'logo',
        'email',
        'phone',
        'country_code',
        'currency_code',
        'timezone',
        'locale',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'plan' => TenantPlan::class,
            'is_trial' => 'boolean',
            'plan_ends_on' => 'date',
            'settings' => 'array',
            'theme_config' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Only a super admin changes it later, so it is not fillable. Seeders run without model events and set it.
        static::creating(fn (Tenant $tenant) => $tenant->subdomain ??= SiteHost::suggest($tenant->slug));
    }

    /** The plan works through its last day at the workspace. Staff keep serving existing bookings after it. */
    public function planEnded(): bool
    {
        return $this->plan_ends_on !== null && $this->plan_ends_on->toDateString() < now($this->timezone)->toDateString();
    }

    /** Who gets the workspace's emails. */
    public function owner(): ?User
    {
        return $this->users()->wherePivot('is_owner', true)->where('users.status', UserStatus::Active)->first();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMember::class);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(TenantInvitation::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BankAccount::class)->orderBy('id');
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_members')->wherePivot('status', 'active');
    }

    public function cancellationPolicy(): HasOne
    {
        return $this->hasOne(CancellationPolicy::class);
    }

    public function paymentAccounts(): HasMany
    {
        return $this->hasMany(PaymentAccount::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(TenantVerification::class);
    }

    public function channelConnections(): HasMany
    {
        return $this->hasMany(ChannelConnection::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function messageTemplates(): HasMany
    {
        return $this->hasMany(MessageTemplate::class);
    }

    public function changeRequests(): HasMany
    {
        return $this->hasMany(ChangeRequest::class);
    }
}
