<?php

namespace App\Http\Resources;

use App\Models\WebsiteDomain;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WebsiteDomain */
class AdminDomainResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'host' => $this->host,
            'status' => $this->status->value,
            'is_primary' => $this->is_primary,
            'failure' => $this->failure?->value,
            'checked_at' => $this->checked_at,
            'verified_at' => $this->verified_at,
            'checks_until' => $this->checks_until,
            'created_at' => $this->created_at,
            'tenant' => [
                'id' => $this->tenant->ulid, 'name' => $this->tenant->name, 'slug' => $this->tenant->slug,
                'status' => $this->tenant->status->value, 'archived_at' => $this->tenant->deleted_at,
            ],
        ];
    }
}
