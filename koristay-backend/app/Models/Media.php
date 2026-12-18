<?php

namespace App\Models;

use App\Enums\MediaStatus;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A photo for a villa website or a unit. Files live under the ULID on the private disk, and a copy of every
 * size goes to the public disk only while the photo is in use.
 */
class Media extends Model
{
    use BelongsToTenant, HasPublicUlid;

    public const DISK = 'media';

    public const PUBLIC_DISK = 'media_public';

    /** Widths of the WebP copies. A narrower photo also keeps its own width. */
    public const WIDTHS = [480, 960, 1600];

    protected $table = 'media';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => MediaStatus::class,
            'variants' => 'array',
            'width' => 'integer',
            'height' => 'integer',
            'bytes' => 'integer',
            'is_public' => 'boolean',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'unit_photos');
    }

    public function path(int|string $size): string
    {
        return $this->ulid.'/'.$size.($size === 'original' ? '' : '.webp');
    }
}
