<?php

namespace App\Http\Resources;

use App\Models\BookingDeposit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BookingDeposit */
class BookingDepositResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'kind' => $this->kind->value,
            'amount' => $this->amount,
            'method' => $this->method?->value,
            'note' => $this->note,
            'recorded_by' => $this->recorder ? ['id' => $this->recorder->ulid, 'name' => $this->recorder->name] : null,
            'created_at' => $this->created_at,
        ];
    }
}
