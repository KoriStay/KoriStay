<?php

namespace App\Models;

use App\Enums\PropertyAccess;
use App\Enums\TenantMemberStatus;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Database\Factories\TenantMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TenantMember extends Model
{
    /** @use HasFactory<TenantMemberFactory> */
    use BelongsToTenant, HasFactory, HasPublicUlid;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => TenantMemberStatus::class,
            'property_access' => PropertyAccess::class,
            'is_owner' => 'boolean',
            'joined_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function propertyMembers(): HasMany
    {
        return $this->hasMany(PropertyMember::class);
    }
}
