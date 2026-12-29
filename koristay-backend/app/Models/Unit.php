<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use App\Models\Scopes\TenantScope;
use Database\Factories\UnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Unit extends Model
{
    /** @use HasFactory<UnitFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'base_price',
        'max_guests',
        'amenities',
        'is_published',
        'weekend_price',
        'min_nights',
    ];

    protected $hidden = ['ical_token'];

    protected function casts(): array
    {
        return [
            'base_price' => 'integer',
            'max_guests' => 'integer',
            'weekend_price' => 'integer',
            'min_nights' => 'integer',
            'amenities' => 'array',
            'is_published' => 'boolean',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function rates(): HasMany
    {
        return $this->hasMany(UnitRate::class);
    }

    public function occupancies(): HasMany
    {
        return $this->hasMany(UnitOccupancy::class);
    }

    /** In the order guests see them. The first is the cover. */
    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'unit_photos')->orderByPivot('position');
    }

    /** Standard amenities have no workspace, so the scope is off. The amenities column still holds the older free text. */
    public function amenityList(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class, 'unit_amenities')->withoutGlobalScope(TenantScope::class);
    }

    public function calendarFeeds(): HasMany
    {
        return $this->hasMany(CalendarFeed::class);
    }

    public function channelMappings(): HasMany
    {
        return $this->hasMany(ChannelUnitMapping::class);
    }

    public function housekeeping(): HasOne
    {
        return $this->hasOne(HousekeepingStatus::class);
    }

    public function maintenanceReports(): HasMany
    {
        return $this->hasMany(MaintenanceReport::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }
}
