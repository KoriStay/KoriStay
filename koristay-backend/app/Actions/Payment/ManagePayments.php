<?php

namespace App\Actions\Payment;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\BookingStatus;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Http\Resources\PaymentResource;
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Support\PropertyVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class ManagePayments
{
    use AsAction;

    /**
     * The ledger of one booking. Entries are never edited or removed: a mistake is corrected with a refund entry,
     * so the history staff and owner see always adds up.
     */
    public function asController(Request $request, int $booking, string $kind = 'payment'): JsonResponse
    {
        if ($request->isMethod('get')) {
            $model = PropertyVisibility::current()->bookings()->findOrFail($booking);

            return PaymentResource::collection($model->payments()->with('recorder:id,ulid,name')->orderBy('id')->get())
                ->additional(['summary' => $this->summary($model)])->response();
        }

        $refund = $kind === PaymentKind::Refund->value;
        WorkspaceAccess::only($request, ['amount', 'method', 'paid_at', 'note']);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'method' => ['required', Rule::in([PaymentMethod::Cash->value, PaymentMethod::BankTransfer->value])],
            'paid_at' => ['sometimes', 'required', 'date', 'before_or_equal:now'],
            // A refund always says why, because it can differ from what the guest expected.
            'note' => [$refund ? 'required' : 'nullable', 'string', 'max:500'],
        ]);

        return WorkspaceAccess::change($request, $refund ? 'payments.refund' : 'payments.record', function (WorkspaceAccess $access) use ($booking, $data, $refund) {
            // The lock makes two entries for one booking wait, so the limits below hold.
            $model = $access->visibility()->bookings()->with('unit:id,property_id')->lockForUpdate()->findOrFail($booking);
            $money = $model->money(fresh: true);

            if ($refund && $data['amount'] > $money['paid'] - $money['refunded']) {
                throw ValidationException::withMessages(['amount' => ['A refund cannot be more than what was paid.']]);
            }
            if (! $refund) {
                abort_if($model->status === BookingStatus::CANCELLED, 409, 'A cancelled booking does not take payments.');
                if ($data['amount'] > $money['balance_due']) {
                    throw ValidationException::withMessages(['amount' => ['The amount is more than what is still due.']]);
                }
            }

            $payment = Payment::record($model, $refund ? PaymentKind::Refund : PaymentKind::Payment, PaymentMethod::from($data['method']),
                $data['amount'], $access->actor, $data['note'] ?? null, isset($data['paid_at']) ? Carbon::parse($data['paid_at'])->utc() : null);
            ActivityLog::record($refund ? 'payment.refunded' : 'payment.recorded', $access->actor, $payment, $model->tenant_id,
                $model->unit->property_id, new: ['amount' => $payment->amount, 'method' => $payment->method->value]);

            return (new PaymentResource($payment->setRelation('recorder', $access->actor)))
                ->additional(['summary' => $this->summary($model, fresh: true)])->response()->setStatusCode(201);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function summary($booking, bool $fresh = false): array
    {
        return ['total_price' => $booking->total_price, 'currency_code' => $booking->currency_code, ...$booking->money($fresh)];
    }
}
