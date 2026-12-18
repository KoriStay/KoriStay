<?php

namespace App\Http\Resources;

use App\Enums\MediaStatus;
use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * A photo as staff see it. Photos that are not in use yet are only reachable through links that expire.
 *
 * @mixin Media
 */
class MediaResource extends JsonResource
{
    public const LINK_MINUTES = 30;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'property_id' => $this->property?->ulid,
            'status' => $this->status,
            'width' => $this->width,
            'height' => $this->height,
            'bytes' => $this->bytes,
            'alt' => ['id' => $this->alt_id, 'en' => $this->alt_en],
            'is_public' => $this->is_public,
            'variants' => $this->variants(),
            'created_at' => $this->created_at,
        ];
    }

    /**
     * The WebP copies from narrow to wide, for srcset.
     *
     * @return list<array{width: int, url: string}>|null
     */
    private function variants(): ?array
    {
        if ($this->status !== MediaStatus::Ready) {
            return null;
        }
        $disk = Storage::disk($this->is_public ? Media::PUBLIC_DISK : Media::DISK);
        $expires = now()->addMinutes(self::LINK_MINUTES);

        return array_map(fn (int $width) => ['width' => $width, 'url' => $this->is_public
            ? $disk->url($this->path($width)) : $disk->temporaryUrl($this->path($width), $expires)], $this->resource->variants);
    }
}
