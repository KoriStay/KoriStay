<?php

namespace App\Actions\Charge;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\BookingStatus;
use App\Enums\ChargeKind;
use App\Http\Resources\BookingChargeResource;
use App\Models\Booking;
use App\Models\BookingCharge;
use App\Models\Service;
use App\Support\PropertyVisibility;
use App\Support\UnitCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/** Extras on the bill of a stay. They come on top of the room, so total_price does not change. */
class ManageBookingCharges
{
    use AsAction;

    private const MAX_PER_BOOKING = 100;

    /** A pending booking may still expire, and a cancelled one is over. Damage may turn up after the guest left. */
    private const STATUSES = [BookingStatus::CONFIRMED, BookingStatus::CHECKED_IN, BookingStatus::COMPLETED];

    public function asController(Request $request, int $booking, ?string $charge = null): JsonResponse
    {
        if ($request->isMethod('get')) {
            $model = PropertyVisibility::current()->bookings()->findOrFail($booking);

            return BookingChargeResource::collection($model->charges()->where('kind', ChargeKind::Charge)->with(['service:id,ulid', 'creator:id,ulid,name'])
                ->orderBy('charged_on')->orderBy('id')->get())->additional(['summary' => $model->bill()])->response();
        }
        $data = $charge === null ? $this->validated($request) : [];

        return WorkspaceAccess::change($request, 'payments.record', function (WorkspaceAccess $access) use ($request, $booking, $charge, $data) {
            // Payments of this booking wait for the same lock, so nobody pays a bill that is changing.
            $model = $access->visibility()->bookings()->with(['unit:id,property_id', 'unit.property:id,ulid,timezone'])->lockForUpdate()->findOrFail($booking);
            if ($charge !== null) {
                return $this->remove($request, $access, $model, $charge);
            }
            abort_unless(in_array($model->status, self::STATUSES, true), 409, 'This booking does not take charges.');
            abort_if($model->charges()->count() >= self::MAX_PER_BOOKING, 409, 'A booking can have at most '.self::MAX_PER_BOOKING.' charges.');

            $service = null;
            if (isset($data['service_id'])) {
                $service = Service::query()->where('is_active', true)->where('ulid', $data['service_id'])->first()
                    ?? throw ValidationException::withMessages(['service_id' => ['The selected service is invalid.']]);
                abort_if($model->currency_code !== $access->tenant->currency_code, 409, 'This booking uses another currency than the services.');
            }
            $line = (new BookingCharge)->forceFill([
                'booking_id' => $model->id, 'service_id' => $service?->id, 'kind' => ChargeKind::Charge, 'description' => $service->name ?? $data['description'],
                'quantity' => $data['quantity'] ?? 1, 'amount' => ($service->price ?? $data['price']) * ($data['quantity'] ?? 1),
                'charged_on' => $this->day($model, $data['charged_on'] ?? null), 'created_by' => $access->actor->id,
            ]);
            $line->save();
            $access->record('charge.added', $line, property: $model->unit->property, new: ['amount' => $line->amount, 'quantity' => $line->quantity]);

            return BookingChargeResource::make($line->setRelation('service', $service)->setRelation('creator', $access->actor))
                ->additional(['summary' => $model->bill(fresh: true)])->response()->setStatusCode(201);
        });
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        WorkspaceAccess::only($request, ['service_id', 'description', 'price', 'quantity', 'charged_on']);

        return $request->validate([
            // A service brings its own name and price.
            'service_id' => ['nullable', 'ulid'],
            'description' => ['nullable', 'required_without:service_id', 'prohibits:service_id', 'string', 'max:255'],
            'price' => ['nullable', 'required_without:service_id', 'prohibits:service_id', 'integer', 'min:0', 'max:999999999'],
            'quantity' => ['sometimes', 'required', 'integer', 'between:1,1000'],
            'charged_on' => ['sometimes', 'required', 'date_format:Y-m-d'],
        ]);
    }

    /** A day of the stay, the one of today when it is on. */
    private function day(Booking $booking, ?string $chosen): string
    {
        [$first, $last] = [$booking->check_in->toDateString(), $booking->check_out->toDateString()];
        if ($chosen !== null && ($chosen < $first || $chosen > $last)) {
            throw ValidationException::withMessages(['charged_on' => ["Choose a day from {$first} to {$last}."]]);
        }

        return $chosen ?? max($first, min($last, UnitCalendar::today($booking->unit)));
    }

    private function remove(Request $request, WorkspaceAccess $access, Booking $booking, string $id): JsonResponse
    {
        WorkspaceAccess::only($request, []);
        $line = $booking->charges()->where('kind', ChargeKind::Charge)->where('ulid', $id)->firstOrFail();
        $money = $booking->money(fresh: true);
        // Payments belong to the whole bill, so a line counts as paid when the rest of the bill is less than what came in.
        abort_if($booking->total_price + $money['charges'] - $line->amount < $money['paid'] - $money['refunded'], 409, 'This charge has been paid. Record a refund first.');
        $line->delete();
        $access->record('charge.removed', $line, property: $booking->unit->property, old: ['amount' => $line->amount, 'quantity' => $line->quantity]);

        return response()->json(['summary' => $booking->bill(fresh: true)]);
    }
}
