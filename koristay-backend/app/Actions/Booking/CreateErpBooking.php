<?php

namespace App\Actions\Booking;

use App\Enums\BookingSource;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Support\PropertyVisibility;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class CreateErpBooking
{
    use AsAction;

    /**
     * Staff may record stays that already started and book unpublished units.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['required', 'integer', 'min:1'],
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            'guests' => ['required', 'integer', 'min:1'],
            'guest_name' => ['required', 'string', 'max:255'],
            'guest_email' => ['required', 'email', 'max:255'],
            'guest_phone' => ['nullable', 'string', 'max:30'],
            'locale' => ['sometimes', 'required', Rule::in(Booking::LOCALES)],
            'internal_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        // Without this a villa could keep working from the console after its plan ended. Existing bookings stay open to staff.
        abort_if(app(TenantContext::class)->get()->planEnded(), 402, 'The plan of this workspace has ended.');
        $validated = $request->validated();

        $unit = PropertyVisibility::current()->units()->with('property:id,ulid')->find($validated['unit_id']);
        if (! $unit) {
            throw ValidationException::withMessages(['unit_id' => ['The selected unit is invalid.']]);
        }

        $booking = CreateBooking::run(
            $unit,
            Arr::except($validated, 'unit_id'),
            BookingSource::ERP_MANUAL,
        );

        return BookingResource::make($booking->setRelation('unit', $unit))->response()->setStatusCode(201);
    }
}
