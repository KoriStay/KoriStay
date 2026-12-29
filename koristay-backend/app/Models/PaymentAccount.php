<?php

namespace App\Models;

use App\Enums\PaymentAccountStatus;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The villa's own account at a payment gateway. Guest money goes there, never to KoriStay. */
class PaymentAccount extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => PaymentAccountStatus::class,
            'card_enabled' => 'boolean',
            'verified_at' => 'immutable_datetime',
        ];
    }

    public function webhooks(): HasMany
    {
        return $this->hasMany(PaymentWebhook::class, 'account_id');
    }
}
