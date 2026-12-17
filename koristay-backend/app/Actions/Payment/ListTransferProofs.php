<?php

namespace App\Actions\Payment;

use App\Http\Resources\TransferProofResource;
use App\Support\PropertyVisibility;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Lorisleiva\Actions\Concerns\AsAction;

class ListTransferProofs
{
    use AsAction;

    /**
     * Every proof a guest sent for one booking, newest first.
     */
    public function asController(int $booking): AnonymousResourceCollection
    {
        $model = PropertyVisibility::current()->bookings()->findOrFail($booking);

        return TransferProofResource::collection($model->transferProofs()->orderByDesc('id')->get());
    }
}
