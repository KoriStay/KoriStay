<?php

namespace App\Models;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\DepositKind;
use App\Enums\PaymentKind;
use App\Enums\PaymentStatus;
use App\Models\Concern\BelongsToTenant;
use App\Models\Scopes\TenantScope;
use App\Support\TenantContext;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * How long a pending booking holds its unit before it is cancelled.
     */
    public const PENDING_HOLD_MINUTES = 60;

    /**
     * Fallback time zone for units not linked to a property yet.
     */
    public const LOCAL_TIMEZONE = 'Asia/Makassar';

    /**
     * Limits for guests booking on a website, because every request holds the unit for an hour.
     * Staff are not limited.
     */
    public const MAX_GUEST_NIGHTS = 90;

    public const MAX_GUEST_YEARS_AHEAD = 2;

    /**
     * Characters of booking_code, without the look-alikes 0, O, 1 and I.
     */
    public const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Languages a guest can book in. Emails to the guest use it.
     */
    public const LOCALES = ['id', 'en'];

    /** Added by scopeWithMoney(). */
    private const SUMS = ['paid_sum', 'refunded_sum', 'charges_sum', 'deposit_in_sum', 'deposit_out_sum'];

    protected $attributes = ['locale' => 'id'];

    protected $fillable = [
        'unit_id',
        'guest_name',
        'guest_email',
        'guest_phone',
        'locale',
        'guests',
        'check_in',
        'check_out',
        'internal_note',
    ];

    protected function casts(): array
    {
        return [
            'check_in' => 'date',
            'check_out' => 'date',
            'guests' => 'integer',
            'status' => BookingStatus::class,
            'source' => BookingSource::class,
            'expires_at' => 'datetime',
            'nightly_rates' => 'array',
            'cancellation_policy' => 'array',
            'commission_rate' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Booking $booking) {
            $isPending = ($booking->status ?? BookingStatus::PENDING) === BookingStatus::PENDING;

            if ($isPending && $booking->expires_at === null) {
                $booking->expires_at = now()->addMinutes(self::PENDING_HOLD_MINUTES);
            }

            if (blank($booking->booking_code)) {
                $booking->booking_code = self::generateCode();
            }

            // Amounts are stored in the workspace currency of the day the booking was made.
            if (! isset($booking->currency_code)) {
                // A tenant created in this request has not read its column defaults back yet.
                $tenant = app(TenantContext::class)->get();
                $booking->currency_code = ($tenant?->id === $booking->tenant_id ? $tenant->getAttributes()['currency_code'] ?? null : null)
                    ?? Tenant::whereKey($booking->tenant_id)->value('currency_code');
            }

            $booking->ensureGuestsFitUnit();
        });

        static::updating(function (Booking $booking) {
            if ($booking->isDirty(['guests', 'unit_id'])) {
                $booking->ensureGuestsFitUnit();
            }
        });

        // Updates that bypass the model, such as the expiry job, release the dates themselves.
        static::saved(function (Booking $booking) {
            if ($booking->wasRecentlyCreated || $booking->wasChanged(['status', 'unit_id', 'check_in', 'check_out'])) {
                UnitOccupancy::syncBooking($booking);
            }
            if ($booking->status === BookingStatus::CHECKED_IN && ($booking->wasRecentlyCreated || $booking->wasChanged(['status', 'unit_id']))) {
                HousekeepingStatus::used($booking);
            }
        });
    }

    /**
     * A random KS-XXXXXX code, unique across all tenants because guests look bookings up by it.
     */
    public static function generateCode(): string
    {
        do {
            $code = 'KS-';

            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (static::withoutGlobalScope(TenantScope::class)->where('booking_code', $code)->exists());

        return $code;
    }

    /**
     * Guests must be between 1 and the unit's max_guests. The unit is read by
     * tenant_id explicitly so this also works without a tenant context.
     *
     * @throws ValidationException
     */
    protected function ensureGuestsFitUnit(): void
    {
        $maxGuests = Unit::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $this->tenant_id)
            ->whereKey($this->unit_id)
            ->value('max_guests');

        if ($this->guests !== null && $this->guests >= 1 && ($maxGuests === null || $this->guests <= $maxGuests)) {
            return;
        }

        throw ValidationException::withMessages([
            'guests' => [$maxGuests === null
                ? 'The number of guests must be at least 1.'
                : "The number of guests must be between 1 and {$maxGuests}."],
        ]);
    }

    /**
     * Adds the extra charges, the deposit and what was paid and refunded, so a list does not ask per booking.
     */
    public function scopeWithMoney(Builder $query): void
    {
        $settled = fn (PaymentKind $kind) => fn (Builder $payments) => $payments->where('kind', $kind)->where('status', PaymentStatus::PAID);
        $query->withSum(['payments as paid_sum' => $settled(PaymentKind::Payment)], 'amount')
            ->withSum(['payments as refunded_sum' => $settled(PaymentKind::Refund)], 'amount')
            ->withSum('charges as charges_sum', 'amount')
            ->withSum(['deposits as deposit_in_sum' => fn (Builder $deposits) => $deposits->where('kind', DepositKind::Received)], 'amount')
            ->withSum(['deposits as deposit_out_sum' => fn (Builder $deposits) => $deposits->where('kind', '!=', DepositKind::Received)], 'amount');
    }

    /**
     * What the guest owes and paid: the room for total_price, and extra charges. A deposit the villa holds is not a
     * payment, so it stays out of the balance. Reads the sums a list already loaded, otherwise asks the database.
     *
     * @return array{charges: int, paid: int, refunded: int, balance_due: int, deposit_held: int, status: string}
     */
    public function money(bool $fresh = false): array
    {
        if ($fresh || ! array_key_exists('paid_sum', $this->attributes)) {
            $sums = self::withoutGlobalScope(TenantScope::class)->withMoney()->whereKey($this->getKey())->toBase()->first();
            foreach (self::SUMS as $sum) {
                $this->attributes[$sum] = $sums?->{$sum};
            }
            $this->syncOriginalAttributes(self::SUMS);
        }
        $paid = (int) $this->attributes['paid_sum'];
        $refunded = (int) $this->attributes['refunded_sum'];
        $kept = $paid - $refunded;
        $charges = (int) $this->attributes['charges_sum'];
        $total = $this->total_price + $charges;

        return [
            'charges' => $charges,
            'paid' => $paid,
            'refunded' => $refunded,
            'balance_due' => max($total - $kept, 0),
            'deposit_held' => (int) $this->attributes['deposit_in_sum'] - (int) $this->attributes['deposit_out_sum'],
            'status' => match (true) {
                $paid === 0 => 'unpaid',
                $kept === 0 => 'refunded',
                $kept < $total => 'partial',
                default => 'paid',
            },
        ];
    }

    /** @return array<string, mixed> */
    public function bill(bool $fresh = false): array
    {
        return ['total_price' => $this->total_price, 'currency_code' => $this->currency_code, ...$this->money($fresh)];
    }

    /**
     * Whether the guest should still transfer. A proof that waits for staff clears expires_at, and after the hold ends
     * the dates can go to someone else. Marketplace bookings are only paid through the gateway.
     */
    public function awaitsTransfer(): bool
    {
        return $this->source === BookingSource::VILLA_WEB && $this->status === BookingStatus::PENDING
            && $this->expires_at !== null && $this->expires_at->isFuture();
    }

    /**
     * The proof staff or the guest last dealt with. Lists load it up front.
     */
    public function latestProof(): HasOne
    {
        return $this->hasOne(TransferProof::class)->latestOfMany();
    }

    public function transferProofs(): HasMany
    {
        return $this->hasMany(TransferProof::class);
    }

    public function setGuestEmailAttribute(string $email): void
    {
        $this->attributes['guest_email'] = strtolower(trim($email));
    }

    public function occupancy(): HasOne
    {
        return $this->hasOne(UnitOccupancy::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function guestAccount(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guest_user_id');
    }

    /** Everyone who stays. The guests column holds how many there are. */
    public function guestList(): HasMany
    {
        return $this->hasMany(BookingGuest::class);
    }

    public function onlineCheckin(): HasOne
    {
        return $this->hasOne(OnlineCheckin::class);
    }

    public function charges(): HasMany
    {
        return $this->hasMany(BookingCharge::class);
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(BookingDeposit::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MessageLog::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function referral(): HasOne
    {
        return $this->hasOne(MarketplaceReferral::class);
    }

    public function channelReservation(): HasOne
    {
        return $this->hasOne(ChannelReservation::class);
    }
}
