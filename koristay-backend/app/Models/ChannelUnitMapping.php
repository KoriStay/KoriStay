<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Which room and rate at the channel manager a unit is. */
class ChannelUnitMapping extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    /** Not named connection, because Eloquent uses that for the database. */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(ChannelConnection::class, 'connection_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
