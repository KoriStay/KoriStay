<?php

namespace App\Models;

use App\Enums\RateKind;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A price for some nights of a unit: a season, or special dates that take precedence over it.
 * starts_on and ends_on are both nights the rate applies to.
 */
class UnitRate extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $fillable = ['name', 'starts_on', 'ends_on', 'price', 'weekend_price', 'min_nights'];

    protected function casts(): array
    {
        return [
            'kind' => RateKind::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'price' => 'integer',
            'weekend_price' => 'integer',
            'min_nights' => 'integer',
        ];
    }

    /**
     * Rates with at least one night between the two dates, both included. whereDate keeps this valid on SQLite.
     */
    public function scopeCovering(Builder $query, string $first, string $last): void
    {
        $query->whereDate('starts_on', '<=', $last)->whereDate('ends_on', '>=', $first);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
