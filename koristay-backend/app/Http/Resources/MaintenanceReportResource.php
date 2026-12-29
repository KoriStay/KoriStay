<?php

namespace App\Http\Resources;

use App\Models\MaintenanceReport;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MaintenanceReport */
class MaintenanceReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = fn (?User $user) => $user ? ['id' => $user->ulid, 'name' => $user->name] : null;

        return [
            'id' => $this->ulid,
            'unit_id' => $this->unit_id,
            'unit_name' => $this->unit->name,
            'property_id' => $this->unit->property?->ulid,
            'status' => $this->resolved_at === null ? 'open' : 'resolved',
            'description' => $this->description,
            'affects_guest' => $this->affects_guest,
            'has_photo' => $this->photo_path !== null,
            'reported_by' => $person($this->reporter),
            'created_at' => $this->created_at,
            'resolved_by' => $person($this->resolver),
            'resolved_at' => $this->resolved_at,
        ];
    }
}
