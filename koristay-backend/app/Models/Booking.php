<?php

namespace App\Models;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Models\Concern\BelongsToTenant;
use App\Models\Scopes\TenantScope;
use Database\Factories\BookingFactory;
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
}
