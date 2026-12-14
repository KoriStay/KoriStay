<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use Database\Factories\PropertyMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertyMember extends Model
{
    /** @use HasFactory<PropertyMemberFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = ['tenant_member_id', 'property_id'];

    public function tenantMember(): BelongsTo
    {
        return $this->belongsTo(TenantMember::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
