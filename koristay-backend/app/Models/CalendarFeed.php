<?php

namespace App\Models;

use App\Enums\CalendarChannel;
use App\Enums\CalendarFeedError;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The connection of a unit with its calendar on another booking site. Both addresses work like passwords. */
class CalendarFeed extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $guarded = ['*'];

    protected $hidden = ['url', 'token'];

    protected function casts(): array
    {
        return [
            'channel' => CalendarChannel::class,
            'url' => 'encrypted',
            'last_error' => CalendarFeedError::class,
            'checked_at' => 'immutable_datetime',
            'last_synced_at' => 'immutable_datetime',
            'read_at' => 'immutable_datetime',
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
