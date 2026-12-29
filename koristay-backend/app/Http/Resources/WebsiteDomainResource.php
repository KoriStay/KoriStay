<?php

namespace App\Http\Resources;

use App\Models\WebsiteDomain;
use App\Support\CustomDomain;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WebsiteDomain */
class WebsiteDomainResource extends JsonResource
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
            // Null before the first check, too. An active host with a failure still works until checks_until.
            'failure' => $this->failure?->value,
            'records' => CustomDomain::records($this->resource),
            'checked_at' => $this->checked_at,
            'verified_at' => $this->verified_at,
            // Pending: scheduled checks end. SSL pending: the certificate must be there. Active: DNS must be right again.
            'checks_until' => $this->checks_until,
        ];
    }
}
