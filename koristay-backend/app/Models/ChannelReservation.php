<?php

namespace App\Models;

use App\Enums\ChannelPaymentModel;
use App\Models\Concern\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A reservation from another site, kept even when it clashes with a booking. */
class ChannelReservation extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return [
            'payment_model' => ChannelPaymentModel::class,
            'is_conflict' => 'boolean',
            'payload' => 'array',
        ];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(ChannelConnection::class, 'connection_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
