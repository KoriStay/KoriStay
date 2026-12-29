<?php

namespace App\Http\Resources;

use App\Models\ChangeRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ChangeRequest */
class ChangeRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = fn (?User $user) => $user ? ['id' => $user->ulid, 'name' => $user->name] : null;

        return [
            'id' => $this->ulid,
            'area' => $this->area->value,
            'status' => $this->status->value,
            'unit_id' => $this->unit_id,
            'unit_name' => $this->unit?->name,
            'property_id' => $this->unit?->property?->ulid,
            'start_date' => $this->starts_on?->toDateString(),
            'end_date' => $this->ends_on?->toDateString(),
            'body' => $this->body,
            'requested_by' => $person($this->requester),
            'created_at' => $this->created_at,
            'reply' => $this->reply,
            'closed_by' => $person($this->closer),
            'closed_at' => $this->closed_at,
            'can_answer' => $this->can_answer,
            'can_cancel' => $this->can_cancel,
        ];
    }
}
