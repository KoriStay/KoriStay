<?php

namespace App\Actions\Payment;

use App\Actions\Booking\NotifyBookings;
use App\Enums\BookingStatus;
use App\Enums\ProofStatus;
use App\Models\Scopes\TenantScope;
use App\Models\TransferProof;
use App\Notifications\OwnerProofReminder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class RemindTransferProofs
{
    use AsAction;

    public string $commandSignature = 'bookings:remind-transfer-proofs';

    public string $commandDescription = 'Remind owners of transfer proofs that have waited for more than a day';

    /**
     * A guest who paid must not lose the booking because staff are slow, so a late answer only reminds the
     * owner, once per proof. Runs from the scheduler without a tenant, so it reads every tenant on purpose.
     *
     * @return int number of reminders sent
     */
    public function handle(): int
    {
        return DB::transaction(function (): int {
            $proofs = TransferProof::withoutGlobalScope(TenantScope::class)
                ->where('status', ProofStatus::Submitted)->whereNull('reminded_at')
                ->where('created_at', '<=', now()->subHours(TransferProof::REMIND_AFTER_HOURS))
                ->lockForUpdate()->orderBy('id')->limit(200)
                ->with(['booking' => fn ($bookings) => $bookings->withoutGlobalScope(TenantScope::class)])->get();

            $sent = 0;
            foreach ($proofs as $proof) {
                $booking = $proof->booking->load(NotifyBookings::mailRelations());
                if ($booking->status === BookingStatus::PENDING && ($owner = NotifyBookings::owner($booking))) {
                    $owner->notify(new OwnerProofReminder($booking));
                    $sent++;
                }
                $proof->forceFill(['reminded_at' => now()])->save();
            }

            return $sent;
        });
    }

    public function asCommand(Command $command): void
    {
        $command->info("Sent {$this->handle()} transfer proof reminder(s).");
    }
}
