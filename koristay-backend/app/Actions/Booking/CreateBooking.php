<?php

namespace App\Actions\Booking;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Exceptions\BookingDatesUnavailableException;
use App\Http\Resources\PublicBookingResource;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Unit;
use App\Models\UnitOccupancy;
use App\Support\EmailText;
use App\Support\StayPricing;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class CreateBooking
{
    use AsAction;

    /**
     * Rules for guests booking on a villa website (source villa_web).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')
                    ->where('tenant_id', app(TenantContext::class)->id())
                    ->where('is_published', true),
            ],
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            'guests' => ['required', 'integer', 'min:1'],
            'guest_name' => ['required', 'string', 'max:255', EmailText::NO_WEB_ADDRESS],
            'guest_email' => ['required', 'email', 'max:255'],
            // Staff call the guest when a transfer or an arrival needs sorting out.
            'guest_phone' => ['required', 'string', 'min:6', 'max:30'],
            'locale' => ['sometimes', 'required', Rule::in(Booking::LOCALES)],
        ];
    }

    /**
     * Prices the stay on the server and frees the unit from expired pending holds first.
     * erp_manual bookings start confirmed, every other source starts pending.
     *
     * @param  array{check_in: string, check_out: string, guests: int, guest_name: string, guest_email: string, guest_phone?: ?string, locale?: string}  $details
     *
     * @throws BookingDatesUnavailableException
     */
    public function handle(Unit $unit, array $details, BookingSource $source): Booking
    {
        return DB::transaction(function () use ($unit, $details, $source): Booking {
            UnitOccupancy::lockNights($unit->id);
            CancelExpiredPendingBookings::run($unit);

            // Covers manual blocks too, which the bookings table knows nothing about.
            if (UnitOccupancy::taken($unit->id, $details['check_in'], $details['check_out'])) {
                throw new BookingDatesUnavailableException;
            }

            $quote = StayPricing::quote($unit, $details['check_in'], $details['check_out']);
            // Staff may record a shorter stay, as they may record one that already started.
            if ($source !== BookingSource::ERP_MANUAL && count($quote['nights']) < $quote['min_nights']) {
                throw ValidationException::withMessages(['check_out' => ["A stay arriving on this date is at least {$quote['min_nights']} nights."]]);
            }

            $booking = new Booking([...$details, 'unit_id' => $unit->id]);
            $booking->total_price = $quote['total'];
            $booking->nightly_rates = $quote['nights'];
            $booking->source = $source;
            $booking->status = $source === BookingSource::ERP_MANUAL ? BookingStatus::CONFIRMED : BookingStatus::PENDING;

            try {
                $booking->save();
            } catch (QueryException $exception) {
                if ($exception->getCode() === '23P01') {
                    throw new BookingDatesUnavailableException(previous: $exception);
                }

                throw $exception;
            }

            ActivityLog::record('booking.created', $source === BookingSource::ERP_MANUAL ? request()->user() : null,
                $booking, $unit->tenant_id, $unit->property_id ?? null, new: ['status' => $booking->status->value, 'source' => $source->value]);
            NotifyBookings::run($booking->newCollection([$booking]));

            return $booking;
        });
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $unit = Unit::with('property:id,timezone')->where('is_published', true)->findOrFail($validated['unit_id']);
        $today = now($unit->property?->timezone ?? Booking::LOCAL_TIMEZONE);
        if ($validated['check_in'] < $today->toDateString()) {
            throw ValidationException::withMessages(['check_in' => ['Check-in cannot be before today at the property.']]);
        }
        if ($validated['check_in'] > $today->addYears(Booking::MAX_GUEST_YEARS_AHEAD)->toDateString()) {
            throw ValidationException::withMessages(['check_in' => ['Check-in can be at most '.Booking::MAX_GUEST_YEARS_AHEAD.' years ahead.']]);
        }
        if ($validated['check_out'] > CarbonImmutable::parse($validated['check_in'])->addDays(Booking::MAX_GUEST_NIGHTS)->toDateString()) {
            throw ValidationException::withMessages(['check_out' => ['A stay can be at most '.Booking::MAX_GUEST_NIGHTS.' nights.']]);
        }

        $booking = $this->handle(
            $unit,
            Arr::except($validated, 'unit_id'),
            BookingSource::VILLA_WEB,
        );

        return PublicBookingResource::make($booking)->response()->setStatusCode(201);
    }
}
