<?php

namespace App\Models;

use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use App\Support\TenantContext;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use BelongsToTenant, HasFactory, HasPublicUlid, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'slug',
        'type',
        'description',
        'email',
        'phone',
        'address',
        'city',
        'province',
        'country_code',
        'postal_code',
        'latitude',
        'longitude',
        'timezone',
        'check_in_time',
        'check_out_time',
        'settings',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $property) {
            if (! isset($property->timezone)) {
                $tenant = app(TenantContext::class)->get();
                $property->timezone = $tenant && $tenant->id === $property->tenant_id ? $tenant->timezone : $property->tenant()->firstOrFail()->timezone;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => PropertyType::class,
            'status' => PropertyStatus::class,
            'settings' => 'array',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function propertyMembers(): HasMany
    {
        return $this->hasMany(PropertyMember::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
