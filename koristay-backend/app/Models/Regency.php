<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A regency, which decides the hotel tax and time zone of a villa. KoriStay manages the list. */
class Regency extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'pbjt_rate' => 'decimal:2',
        ];
    }

    public function areas(): HasMany
    {
        return $this->hasMany(Area::class);
    }
}
