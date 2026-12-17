<?php

namespace App\Actions\Payment;

use App\Actions\Access\WorkspaceAccess;
use App\Actions\Booking\ChangeBookingStatus;
use App\Actions\Booking\NotifyBookings;
use App\Enums\BookingStatus;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\ProofRejection;
use App\Enums\ProofStatus;
use App\Http\Resources\TransferProofResource;
use App\Models\Payment;
use App\Models\TransferProof;
use App\Notifications\GuestProofRejected;
use App\Support\PropertyVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReviewTransferProofs
{
    use AsAction;

    /**
     * Without a decision the file itself is returned.
     */
    public function asController(Request $request, string $proof, ?string $decision = null): TransferProofResource|StreamedResponse
    {
        if ($decision === null) {
            return $this->file($this->visible(PropertyVisibility::current())->where('ulid', $proof)->firstOrFail());
        }

        $accept = $decision === 'accept';
        WorkspaceAccess::only($request, $accept ? ['amount'] : ['reason', 'message']);
        $data = $request->validate($accept
            ? ['amount' => ['sometimes', 'required', 'integer', 'min:1', 'max:999999999999']]
            : ['reason' => ['required', Rule::enum(ProofRejection::class)], 'message' => ['nullable', 'string', 'max:500']]);

        return WorkspaceAccess::change($request, 'payments.record', function (WorkspaceAccess $access) use ($proof, $accept, $data) {
            // Answering a proof also confirms or releases the booking.
            $access->ensureGrantable(['bookings.update']);
            $scope = $access->visibility();
            $model = $this->visible($scope)->where('ulid', $proof)->lockForUpdate()->firstOrFail();
            $booking = $scope->bookings()->lockForUpdate()->findOrFail($model->booking_id);
            abort_unless($model->status === ProofStatus::Submitted && $booking->status === BookingStatus::PENDING, 409, 'This proof has already been handled.');

            $review = ['reviewed_by' => $access->actor->id, 'reviewed_at' => now()];
            if ($accept) {
                $due = $booking->money(fresh: true)['balance_due'];
                $amount = $data['amount'] ?? $due;
                if ($amount > $due || $amount < 1) {
                    throw ValidationException::withMessages(['amount' => ['The amount is more than what is still due.']]);
                }
                $model->forceFill(['status' => ProofStatus::Accepted, ...$review])->save();
                $payment = Payment::record($booking, PaymentKind::Payment, PaymentMethod::BankTransfer, $amount, $access->actor, proof: $model);
                ChangeBookingStatus::run($booking->id, BookingStatus::CONFIRMED);
                $access->record('proof.accepted', $model, old: ['status' => ProofStatus::Submitted->value], new: ['status' => ProofStatus::Accepted->value, 'amount' => $payment->amount]);
            } else {
                $model->forceFill(['status' => ProofStatus::Rejected, 'reject_reason' => $data['reason'], 'reject_message' => $data['message'] ?? null, ...$review])->save();
                $booking->forceFill(['expires_at' => now()->addMinutes(TransferProof::RETRY_MINUTES)])->save();
                $booking->load(NotifyBookings::mailRelations());
                Notification::route('mail', $booking->guest_email)
                    ->notify((new GuestProofRejected($booking, $model->reject_reason, $model->reject_message))->locale($booking->locale));
                $access->record('proof.rejected', $model, old: ['status' => ProofStatus::Submitted->value], new: ['status' => ProofStatus::Rejected->value, 'reason' => $model->reject_reason->value]);
            }

            return new TransferProofResource($model);
        });
    }

    private function visible(PropertyVisibility $scope): Builder
    {
        return TransferProof::query()->whereIn('booking_id', $scope->bookings()->select('id'));
    }

    private function file(TransferProof $proof): StreamedResponse
    {
        abort_unless(Storage::disk(TransferProof::DISK)->exists($proof->path), 404);

        // The file comes from a guest. It is sent with its checked type, never sniffed, cached or run as a page.
        return Storage::disk(TransferProof::DISK)->response($proof->path, 'bukti-transfer-'.$proof->ulid.'.'.pathinfo($proof->path, PATHINFO_EXTENSION), [
            'Content-Type' => $proof->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
