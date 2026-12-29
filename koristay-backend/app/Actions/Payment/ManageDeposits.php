<?php

namespace App\Actions\Payment;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\BookingStatus;
use App\Enums\DepositKind;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Http\Resources\BookingDepositResource;
use App\Models\BookingDeposit;
use App\Models\Payment;
use App\Support\PropertyVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/** The security deposit of a stay: received, given back, or kept for part of the bill. */
class ManageDeposits
{
    use AsAction;

    public function asController(Request $request, int $booking, string $kind = 'received'): JsonResponse
    {
        if ($request->isMethod('get')) {
            $model = PropertyVisibility::current()->bookings()->findOrFail($booking);

            return BookingDepositResource::collection($model->deposits()->with('recorder:id,ulid,name')->orderBy('id')->get())
                ->additional(['summary' => $model->bill()])->response();
        }

        $kind = DepositKind::from($kind);
        $used = $kind === DepositKind::Used;
        WorkspaceAccess::only($request, $used ? ['amount', 'note'] : ['amount', 'method', 'note']);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'method' => [Rule::requiredIf(! $used), Rule::in([PaymentMethod::Cash->value, PaymentMethod::BankTransfer->value])],
            // The guest can ask why the villa kept money.
            'note' => [$used ? 'required' : 'nullable', 'string', 'max:500'],
        ]);

        return WorkspaceAccess::change($request, 'payments.record', function (WorkspaceAccess $access) use ($booking, $kind, $used, $data) {
            // Payments and charges wait for this lock too, so the limits below hold.
            $model = $access->visibility()->bookings()->with(['unit:id,property_id', 'unit.property:id,ulid'])->lockForUpdate()->findOrFail($booking);
            $money = $model->money(fresh: true);
            $most = match ($kind) {
                DepositKind::Received => null,
                DepositKind::Returned => $money['deposit_held'],
                DepositKind::Used => min($money['deposit_held'], $money['balance_due']),
            };
            // Given back at any time, also when the booking was cancelled.
            $open = match ($kind) {
                DepositKind::Received => [BookingStatus::CONFIRMED, BookingStatus::CHECKED_IN],
                DepositKind::Returned => BookingStatus::cases(),
                DepositKind::Used => [BookingStatus::CONFIRMED, BookingStatus::CHECKED_IN, BookingStatus::COMPLETED],
            };
            abort_unless(in_array($model->status, $open, true), 409, 'This booking does not take that.');
            if ($most !== null && $data['amount'] > $most) {
                throw ValidationException::withMessages(['amount' => [$used ? 'The amount is more than the deposit or what is still due.' : 'The amount is more than the deposit.']]);
            }

            $payment = $used ? Payment::record($model, PaymentKind::Payment, PaymentMethod::Deposit, $data['amount'], $access->actor, $data['note']) : null;
            $entry = (new BookingDeposit)->forceFill([
                'booking_id' => $model->id, 'kind' => $kind, 'amount' => $data['amount'], 'method' => $used ? null : $data['method'],
                'payment_id' => $payment?->id, 'note' => $data['note'] ?? null, 'recorded_by' => $access->actor->id,
            ]);
            $entry->save();
            $access->record("deposit.{$kind->value}", $entry, property: $model->unit->property, new: ['amount' => $entry->amount, ...($used ? [] : ['method' => $data['method']])]);

            return BookingDepositResource::make($entry->setRelation('recorder', $access->actor))
                ->additional(['summary' => $model->bill(fresh: true)])->response()->setStatusCode(201);
        });
    }
}
