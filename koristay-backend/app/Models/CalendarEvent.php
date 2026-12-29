<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Nights that another calendar closes. It only takes the nights that nothing else has. ends_on is exclusive. */
class CalendarEvent extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'is_conflict' => 'boolean',
            'handled_at' => 'immutable_datetime',
        ];
    }

    public function feed(): BelongsTo
    {
        return $this->belongsTo(CalendarFeed::class, 'calendar_feed_id');
    }

    public function occupancies(): HasMany
    {
        return $this->hasMany(UnitOccupancy::class);
    }
}
