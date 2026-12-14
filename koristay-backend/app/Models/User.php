<?php

namespace App\Models;

use App\Enums\UserStatus;
use App\Models\Concern\HasPublicUlid;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'phone', 'avatar', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPublicUlid, HasRoles, Notifiable;

    protected $attributes = [
        'status' => 'active',
        'is_super_admin' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'is_super_admin' => 'boolean',
            'status' => UserStatus::class,
        ];
    }

    public function setEmailAttribute(string $email): void
    {
        $this->attributes['email'] = strtolower(trim($email));
    }

    // Phase 1 only delegates permissions through the workspace's roles.
    public function hasPermissionTo($permission, ?string $guardName = null): bool
    {
        return $this->hasPermissionViaRole($this->filterPermission($permission, $guardName));
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMember::class);
    }

    // Workspace selection runs before a tenant has been resolved.
    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_members')
            ->wherePivot('status', 'active')
            ->where('tenants.status', 'active')
            ->withPivot(['is_owner', 'property_access']);
    }
}
