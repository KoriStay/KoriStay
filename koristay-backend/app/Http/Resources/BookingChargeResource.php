<?php

namespace App\Http\Resources;

use App\Models\BookingCharge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BookingCharge */
class BookingChargeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            // Null for something that is not in the villa's list.
            'service_id' => $this->service?->ulid,
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit_price' => intdiv($this->amount, $this->quantity),
            'amount' => $this->amount,
            'charged_on' => $this->charged_on->toDateString(),
            'created_by' => $this->creator ? ['id' => $this->creator->ulid, 'name' => $this->creator->name] : null,
            'created_at' => $this->created_at,
        ];
    }
}
