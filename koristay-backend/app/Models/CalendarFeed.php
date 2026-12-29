<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The calendar of a unit on another booking site. Its address works like a password. */
class CalendarFeed extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $guarded = ['*'];

    protected $hidden = ['url'];

    protected function casts(): array
    {
        return [
            'url' => 'encrypted',
            'last_synced_at' => 'immutable_datetime',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(CalendarEvent::class);
    }
}
