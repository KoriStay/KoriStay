<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** What a guest gets back after cancelling. Each booking keeps a copy from the day it was made. */
class CancellationPolicy extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'free_until_days' => 'integer',
            'refund_percent' => 'integer',
        ];
    }
}
