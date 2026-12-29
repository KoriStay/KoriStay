<?php

namespace App\Actions\Booking;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\BookingStatus;
use App\Http\Resources\BookingResource;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

class CompleteBooking
{
    use AsAction;

    /** A guest who left has to be recorded, even with money open. Then staff say why. */
    public function asController(Request $request, int $booking): BookingResource
    {
        WorkspaceAccess::only($request, ['reason']);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return BookingResource::make(ChangeBookingStatus::run($booking, BookingStatus::COMPLETED, $reason));
    }
}
