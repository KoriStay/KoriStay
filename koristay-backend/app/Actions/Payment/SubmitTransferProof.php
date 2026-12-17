<?php

namespace App\Actions\Payment;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\ProofStatus;
use App\Http\Resources\PublicBookingResource;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Scopes\TenantScope;
use App\Models\TransferProof;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class SubmitTransferProof
{
    use AsAction;

    public const MAX_KILOBYTES = 5120;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'booking_code' => ['required', 'string', 'max:20'],
            'guest_email' => ['required', 'email', 'max:255'],
            // The type is read from the content, not from the name the guest gave the file.
            'file' => ['required', File::types(['jpg', 'jpeg', 'png', 'webp', 'pdf'])->max(self::MAX_KILOBYTES)],
        ];
    }

    /**
     * The code and email must both match, as in the lookup. A proof handed in before the hold ends keeps the
     * dates until staff answer, so the expiry job leaves the booking alone from here on.
     */
    public function asController(ActionRequest $request): JsonResponse
    {
        $file = $request->file('file');

        $booking = DB::transaction(function () use ($request, $file) {
            $booking = Booking::query()->where('booking_code', Str::upper(trim($request->string('booking_code'))))
                ->where('guest_email', Str::lower(trim($request->string('guest_email'))))->lockForUpdate()->first();
            abort_if($booking === null, 404, 'Booking not found.');
            abort_unless($booking->source === BookingSource::VILLA_WEB && $booking->status === BookingStatus::PENDING, 409, 'This booking does not take a transfer proof.');
            abort_if($booking->expires_at?->isPast(), 409, 'This booking has expired.');
            abort_if($booking->transferProofs()->where('status', ProofStatus::Submitted)->exists(), 409, 'A proof is already waiting to be checked.');

            $proof = new TransferProof;
            $proof->ulid = $proof->newUniqueId();
            // Stored outside the web root under a name the guest did not choose.
            $path = $file->storeAs("transfer-proofs/{$booking->tenant_id}", $proof->ulid.'.'.$file->extension(), TransferProof::DISK);
            abort_if($path === false, 500, 'The file could not be stored.');
            $proof->forceFill([
                'tenant_id' => $booking->tenant_id, 'booking_id' => $booking->id, 'path' => $path,
                'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'status' => ProofStatus::Submitted,
            ])->save();
            $booking->forceFill(['expires_at' => null])->save();

            ActivityLog::record('proof.submitted', null, $proof, $booking->tenant_id,
                Unit::withoutGlobalScope(TenantScope::class)->whereKey($booking->unit_id)->value('property_id'), new: ['status' => ProofStatus::Submitted->value]);

            return $booking->setRelation('latestProof', $proof);
        });

        return PublicBookingResource::make($booking)->response()->setStatusCode(201);
    }
}
