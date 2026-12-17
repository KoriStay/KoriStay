<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'kind' => $this->kind->value,
            'method' => $this->method->value,
            'amount' => $this->amount,
            'currency_code' => $this->currency_code,
            'status' => $this->status->value,
            'paid_at' => $this->paid_at,
            'note' => $this->note,
            'recorded_by' => $this->recorder ? ['id' => $this->recorder->ulid, 'name' => $this->recorder->name] : null,
            'created_at' => $this->created_at,
        ];
    }
}
