<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'user' => ['id' => $this->user->ulid, 'name' => $this->user->name, 'email' => $this->user->email],
            'status' => $this->status->value,
            'property_access' => $this->property_access->value,
            'roles' => $this->user->roles->map(fn ($role) => ['id' => $role->ulid, 'name' => $role->name]),
        ];
    }
}
