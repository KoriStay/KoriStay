<?php

namespace App\Models;

use App\Enums\ChannelConnectionStatus;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A workspace's account at the channel manager. */
class ChannelConnection extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => ChannelConnectionStatus::class,
            'connected_at' => 'immutable_datetime',
        ];
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(ChannelUnitMapping::class, 'connection_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(ChannelReservation::class, 'connection_id');
    }
}
