<?php

namespace App\Models;

use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A place guests search for on the marketplace, such as Ubud. KoriStay manages the list. */
class Area extends Model
{
    use HasPublicUlid;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'auto_faq' => 'boolean',
        ];
    }

    /** Prefills new villas in this area. */
    public function regency(): BelongsTo
    {
        return $this->belongsTo(Regency::class);
    }

    public function oldSlugs(): HasMany
    {
        return $this->hasMany(AreaSlug::class);
    }

    public function faqs(): HasMany
    {
        return $this->hasMany(AreaFaq::class);
    }
}
