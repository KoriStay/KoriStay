<?php

namespace App\Http\Resources;

use App\Enums\WebsiteDomainStatus;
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
            // Null before the first check, too.
            'failure' => $this->failure?->value,
            'records' => CustomDomain::records($this->resource),
            'checked_at' => $this->checked_at,
            'verified_at' => $this->verified_at,
            // Past this time only the check button looks again.
            'checks_until' => $this->status === WebsiteDomainStatus::Pending ? $this->checks_until : null,
        ];
    }
}
