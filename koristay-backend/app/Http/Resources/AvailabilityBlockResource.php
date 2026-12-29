<?php

namespace App\Http\Resources;

use App\Enums\OccupancyKind;
use App\Models\UnitOccupancy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dates staff closed by hand or that came from another calendar. end_date is the first day the unit is free again.
 *
 * @mixin UnitOccupancy
 */
class AvailabilityBlockResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'kind' => $this->kind->value,
            // Only for nights that another calendar closed.
            'channel' => $this->kind === OccupancyKind::External ? $this->calendarEvent->feed->channel->value : null,
            'unit_id' => $this->unit_id,
            'unit_name' => $this->unit->name,
            'property_id' => $this->unit->property?->ulid,
            'start_date' => $this->starts_on->toDateString(),
            'end_date' => $this->ends_on->toDateString(),
            'reason' => $this->reason?->value,
            'note' => $this->note,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
