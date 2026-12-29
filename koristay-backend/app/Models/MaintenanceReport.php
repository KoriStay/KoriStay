<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something broken in a unit. */
class MaintenanceReport extends Model
{
    use BelongsToTenant, HasPublicUlid;

    public const DISK = 'local';

    protected $guarded = ['*'];

    protected $hidden = ['photo_path'];

    protected function casts(): array
    {
        return [
            'affects_guest' => 'boolean',
            'resolved_at' => 'immutable_datetime',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
