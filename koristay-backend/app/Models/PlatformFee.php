<?php

namespace App\Models;

use App\Enums\PlatformFeeKind;
use App\Models\Concern\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** KoriStay's share of an online payment. It goes back in proportion to what the guest is refunded. */
class PlatformFee extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'kind' => PlatformFeeKind::class,
            'rate' => 'decimal:2',
            'base_amount' => 'integer',
            'amount' => 'integer',
            'refunded_amount' => 'integer',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
