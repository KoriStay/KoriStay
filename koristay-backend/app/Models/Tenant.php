<?php

namespace App\Models;

use App\Enums\TenantStatus;
use App\Models\Concern\HasPublicUlid;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasPublicUlid, SoftDeletes;

    protected $attributes = ['timezone' => 'Asia/Makassar', 'status' => 'pending_activation'];

    protected $fillable = [
        'name',
        'slug',
        'custom_domain',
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
            'settings' => 'array',
            'theme_config' => 'array',
        ];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMember::class);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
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
}
