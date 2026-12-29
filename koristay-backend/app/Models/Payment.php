<?php

namespace App\Models;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Carbon\CarbonInterface;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use BelongsToTenant, HasFactory, HasPublicUlid;

    protected $fillable = [
        'booking_id',
        'gateway',
        'external_id',
        'raw_payload',
    ];

    protected $hidden = [
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'status' => PaymentStatus::class,
            'kind' => PaymentKind::class,
            'method' => PaymentMethod::class,
            'paid_at' => 'datetime',
            'raw_payload' => 'array',
        ];
    }

    /**
     * Money that staff saw arrive or handed back. KoriStay only keeps the record.
     */
    public static function record(Booking $booking, PaymentKind $kind, PaymentMethod $method, int $amount, ?User $by, ?string $note = null, ?CarbonInterface $paidAt = null, ?TransferProof $proof = null): self
    {
        $payment = new self;
        $payment->forceFill([
            'tenant_id' => $booking->tenant_id, 'booking_id' => $booking->id, 'gateway' => 'manual',
            'kind' => $kind, 'method' => $method, 'amount' => $amount, 'currency_code' => $booking->currency_code,
            'status' => PaymentStatus::PAID, 'paid_at' => $paidAt ?? now(), 'note' => $note,
            'recorded_by' => $by?->id, 'transfer_proof_id' => $proof?->id,
        ])->save();

        return $payment;
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function platformFees(): HasMany
    {
        return $this->hasMany(PlatformFee::class);
    }

    public function webhooks(): HasMany
    {
        return $this->hasMany(PaymentWebhook::class);
    }
}
