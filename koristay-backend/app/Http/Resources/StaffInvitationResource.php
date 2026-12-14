<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffInvitationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'email' => $this->email,
            'role' => ['id' => $this->role->ulid, 'name' => $this->role->name],
            'status' => $this->expires_at->isFuture() ? 'pending' : 'expired',
            'expires_at' => $this->expires_at->toISOString(),
        ];
    }
}
