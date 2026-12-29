<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone who stays, with the passport details immigration asks for foreign guests. */
class BookingGuest extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $guarded = ['*'];

    protected $hidden = ['passport_number', 'passport_path'];

    protected function casts(): array
    {
        return [
            'passport_number' => 'encrypted',
            'apoa_in_at' => 'immutable_datetime',
            'apoa_out_at' => 'immutable_datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
