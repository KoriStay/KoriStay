<?php

namespace App\Http\Resources;

use App\Models\TransferProof;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A transfer proof as staff see it. The file itself is fetched from its own endpoint.
 *
 * @mixin TransferProof
 */
class TransferProofResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'booking_id' => $this->booking_id,
            'status' => $this->status->value,
            'mime' => $this->mime,
            'size' => $this->size,
            'submitted_at' => $this->created_at,
            'overdue' => $this->overdue(),
            'reject_reason' => $this->reject_reason?->value,
            'reject_message' => $this->reject_message,
            'reviewed_at' => $this->reviewed_at,
        ];
    }
}
