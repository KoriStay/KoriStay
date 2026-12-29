<?php

namespace App\Models;

use App\Enums\UnitCondition;
use App\Models\Concern\BelongsToTenant;
use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How clean a unit is now, apart from the status of its booking. A unit without a row is ready. */
class HousekeepingStatus extends Model
{
    use BelongsToTenant;

    public const CREATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => UnitCondition::class,
            'started_at' => 'immutable_datetime',
            'cleaned_at' => 'immutable_datetime',
        ];
    }

    /**
     * A guest checked in or moved to this unit, so it needs cleaning from now on. It counts as occupied until the
     * guest leaves or staff start cleaning. Runs inside the booking's own transaction.
     */
    public static function used(Booking $booking): void
    {
        // Staff who change this unit at the same moment hold this lock too.
        Tenant::withTrashed()->whereKey($booking->tenant_id)->lockForUpdate()->value('id');
        $status = self::withoutGlobalScope(TenantScope::class)->where('unit_id', $booking->unit_id)->first()
            ?? (new self)->forceFill(['tenant_id' => $booking->tenant_id, 'unit_id' => $booking->unit_id]);
        $status->forceFill(['status' => UnitCondition::Dirty, 'started_at' => null, 'cleaned_at' => null, 'updated_by' => null])->save();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
