<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

/**
 * Something a villa or unit offers. KoriStay's standard amenities have no workspace, so listing them needs the tenant
 * scope removed. A villa may only link those and its own.
 */
class Amenity extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'is_filter' => 'boolean',
        ];
    }
}
