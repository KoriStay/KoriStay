<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A guest the marketplace sent to a villa. A booking before expires_at still pays commission. */
class MarketplaceReferral extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'clicked_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
