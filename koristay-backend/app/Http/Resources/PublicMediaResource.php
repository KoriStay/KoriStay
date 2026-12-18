<?php

namespace App\Http\Resources;

use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A photo as guests see it on a villa website. Only the editor's preview receives photos that are still private,
 * through links that expire.
 *
 * @mixin Media
 */
class PublicMediaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'alt' => ['id' => $this->alt_id, 'en' => $this->alt_en],
            'width' => $this->width,
            'height' => $this->height,
            'variants' => MediaResource::variants($this->resource),
        ];
    }
}
