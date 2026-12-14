<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    /** @use HasFactory<RoleFactory> */
    use BelongsToTenant, HasFactory, HasPublicUlid;

    protected $fillable = ['name', 'guard_name', 'description'];

    public static function create(array $attributes = []): static
    {
        return static::query()->create($attributes);
    }

    protected static function booted(): void
    {
        static::saving(function (self $role) {
            if (in_array(strtolower(trim($role->name)), ['owner', 'super_admin'], true)) {
                throw new \InvalidArgumentException('This role name is reserved.');
            }
        });
        static::creating(function (self $role) {
            if (! $role->tenant_id) {
                throw new \LogicException('A workspace is required for a custom role.');
            }
        });
    }
}
