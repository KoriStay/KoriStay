<?php

namespace App\Models;

use App\Enums\ChangeRequestArea;
use App\Enums\ChangeRequestStatus;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A change that staff ask for, because they may only look at it themselves. */
class ChangeRequest extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'area' => ChangeRequestArea::class,
            'status' => ChangeRequestStatus::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'closed_at' => 'immutable_datetime',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
