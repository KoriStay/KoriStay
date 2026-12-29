<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An address an area had before it was renamed. */
class AreaSlug extends Model
{
    protected $guarded = ['*'];

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }
}
