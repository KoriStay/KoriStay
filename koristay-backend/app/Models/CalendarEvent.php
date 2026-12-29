<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dates found in another calendar. They only take the unit when nothing else has it. ends_on is exclusive. */
class CalendarEvent extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'is_conflict' => 'boolean',
        ];
    }

    public function feed(): BelongsTo
    {
        return $this->belongsTo(CalendarFeed::class, 'calendar_feed_id');
    }

    public function occupancy(): BelongsTo
    {
        return $this->belongsTo(UnitOccupancy::class, 'occupancy_id');
    }
}
