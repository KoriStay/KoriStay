<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Exceptions\BookingDatesUnavailableException;
use App\Http\Resources\BookingResource;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\UnitOccupancy;
use App\Support\PropertyVisibility;
use App\Support\StayPricing;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdateBooking
{
    use AsAction;

    /**
     * Staff are not held to the limits of a website booking, as in CreateErpBooking.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'check_in' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'check_out' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'guests' => ['sometimes', 'required', 'integer', 'min:1'],
            'guest_name' => ['sometimes', 'required', 'string', 'max:255'],
            'guest_email' => ['sometimes', 'required', 'email', 'max:255'],
            'guest_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'locale' => ['sometimes', 'required', Rule::in(Booking::LOCALES)],
            'internal_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Changes a booking in place, so the guest keeps the booking code. Moving the stay prices its new nights at
     * today's rates and leaves the nights it keeps as booked. The note can be edited at any time, everything else only while the booking is active.
     */
    public function asController(ActionRequest $request, int $booking): BookingResource
    {
        $data = $request->validated();
        if (! $data) {
            throw ValidationException::withMessages(['booking' => ['Provide at least one field.']]);
        }

        return DB::transaction(function () use ($data, $booking) {
            $scope = PropertyVisibility::current();
            $model = $scope->bookings()->with(['unit:id,name,property_id,base_price,weekend_price,min_nights', 'unit.property:id,ulid'])->lockForUpdate()->findOrFail($booking);

            if (Arr::except($data, 'internal_note')) {
                abort_unless(in_array($model->status, UnitOccupancy::HOLDING, true), 409, 'Only an active booking can be changed.');
                abort_if($model->status === BookingStatus::PENDING && $model->expires_at?->isPast(), 409, 'This booking has expired.');
            }

            $from = $data['check_in'] ?? $model->check_in->toDateString();
            $until = $data['check_out'] ?? $model->check_out->toDateString();
            if ($until <= $from) {
                throw ValidationException::withMessages(['check_out' => ['Check-out must be after check-in.']]);
            }
            if ($model->status === BookingStatus::CHECKED_IN && $from !== $model->check_in->toDateString()) {
                throw ValidationException::withMessages(['check_in' => ['The guest has already checked in.']]);
            }

            $unit = $model->unit;
            if (Arr::hasAny($data, ['unit_id', 'check_in', 'check_out'])) {
                UnitOccupancy::lockNights($data['unit_id'] ?? $unit->id);
            }
            if (($data['unit_id'] ?? $unit->id) !== $unit->id) {
                $unit = $scope->units()->with('property:id,ulid')->find($data['unit_id']);
                if (! $unit) {
                    throw ValidationException::withMessages(['unit_id' => ['The selected unit is invalid.']]);
                }
            }

            $before = $this->state($model);
            $moved = $unit->id !== $model->unit_id || $from !== $before['check_in'] || $until !== $before['check_out'];
            if ($moved) {
                CancelExpiredPendingBookings::run($unit);
                if (UnitOccupancy::taken($unit->id, $from, $until, $model->occupancy()->first())) {
                    throw new BookingDatesUnavailableException;
                }
                // Nights the guest keeps in the same unit keep the price they were booked at. Only new nights are priced today.
                $kept = $unit->id === $model->unit_id ? array_column($model->nightly_rates ?? [], 'price', 'date') : [];
                $nights = array_map(fn (array $night) => ['date' => $night['date'], 'price' => $kept[$night['date']] ?? $night['price']],
                    StayPricing::quote($unit, $from, $until)['nights']);
                $model->nightly_rates = $nights;
                $model->total_price = array_sum(array_column($nights, 'price'));
            }

            $model->fill($data);
            $fields = array_keys(array_intersect_key($data, $model->getDirty()));
            try {
                $model->save();
            } catch (QueryException $exception) {
                // Another request took the nights between the check above and this save.
                if ($exception->getCode() === '23P01') {
                    throw new BookingDatesUnavailableException(previous: $exception);
                }

                throw $exception;
            }

            if ($fields) {
                // Guest details stay out of the log. Only the names of the changed fields are kept.
                $after = $this->state($model);
                $changed = array_keys(array_filter($after, fn ($value, $key) => $value !== $before[$key], ARRAY_FILTER_USE_BOTH));
                ActivityLog::record('booking.updated', request()->user(), $model, $model->tenant_id, $unit->property_id,
                    Arr::only($before, $changed), Arr::only($after, $changed), ['fields' => $fields]);
            }

            return BookingResource::make($model->setRelation('unit', $unit));
        });
    }

    /**
     * @return array{check_in: string, check_out: string, unit: int, guests: int, total_price: int}
     */
    private function state(Booking $booking): array
    {
        return [
            'check_in' => $booking->check_in->toDateString(),
            'check_out' => $booking->check_out->toDateString(),
            'unit' => $booking->unit_id,
            'guests' => $booking->guests,
            'total_price' => $booking->total_price,
        ];
    }
}
