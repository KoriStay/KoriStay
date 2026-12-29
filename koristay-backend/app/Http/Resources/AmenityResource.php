<?php

namespace App\Http\Resources;

use App\Models\Amenity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Amenity */
class AmenityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'level' => $this->level->value,
            ...self::brief($this->resource),
            'is_standard' => $this->tenant_id === null,
        ];
    }

    /**
     * What guests see. key is null for an amenity of the villa's own.
     *
     * @return array{key: ?string, name: array{id: string, en: ?string}}
     */
    public static function brief(Amenity $amenity): array
    {
        return ['key' => $amenity->key, 'name' => ['id' => $amenity->name_id, 'en' => $amenity->name_en]];
    }
}
