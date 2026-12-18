<?php

namespace App\Http\Resources;

use App\Models\WebsiteVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebsiteVersion
 */
class WebsiteVersionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'number' => $this->number,
            'schema_version' => $this->schema_version,
            'restored_from' => $this->restored_from,
            'published_at' => $this->published_at,
            'published_by' => $this->publisher ? ['id' => $this->publisher->ulid, 'name' => $this->publisher->name] : null,
        ];
    }
}
