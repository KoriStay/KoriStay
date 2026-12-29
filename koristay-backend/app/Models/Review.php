<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A guest's review of a finished stay. Without submitted_at the guest only has the link. The villa can reply, but not
 * change or remove it.
 */
class Review extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $guarded = ['*'];

    protected $hidden = ['token_hash', 'private_note'];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'aspects' => 'array',
            'is_hidden' => 'boolean',
            'submitted_at' => 'immutable_datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function replier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ReviewReport::class);
    }
}
