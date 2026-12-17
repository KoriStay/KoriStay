<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Enums\ProofStatus;
use App\Http\Resources\BookingResource;
use App\Support\PropertyVisibility;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class ListBookings
{
    use AsAction;

    /**
     * Date filters are validated here because an invalid date breaks the Postgres query.
     * They use whereDate() because SQLite stores date columns as "Y-m-d H:i:s" text.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'filter.property_id' => ['sometimes', 'ulid'],
            'filter.check_in_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.check_in_to' => ['nullable', 'date_format:Y-m-d'],
            'filter.stay_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.stay_to' => ['nullable', 'date_format:Y-m-d'],
            'filter.search' => ['sometimes', 'string', 'max:100'],
            'filter.guest_email' => ['sometimes', 'email', 'max:255'],
            'filter.transfer_proof' => ['sometimes', 'in:waiting'],
        ];
    }

    /**
     * Filters: status (comma separated), unit_id, property_id, check_in_from, check_in_to, stay_from, stay_to,
     * search (guest name, email, phone or booking code) and guest_email (one guest's bookings).
     * The stay filters keep every booking present in the range, including its check out day.
     * Sorts: check_in, created_at (prefix "-" for descending). Default: latest check in first.
     */
    public function handle(int $perPage = 20): LengthAwarePaginator
    {
        return QueryBuilder::for(PropertyVisibility::current()->bookings()->withMoney()->with(['unit:id,name,property_id', 'unit.property:id,ulid', 'latestProof']))
            ->allowedFilters(
                AllowedFilter::exact('status'),
                AllowedFilter::exact('unit_id'),
                AllowedFilter::callback('property_id', fn (Builder $query, string $id) => $query->whereHas('unit.property', fn ($q) => $q->where('ulid', $id))),
                AllowedFilter::callback('check_in_from', fn (Builder $query, string $date) => $query->whereDate('check_in', '>=', $date)),
                AllowedFilter::callback('check_in_to', fn (Builder $query, string $date) => $query->whereDate('check_in', '<=', $date)),
                AllowedFilter::callback('stay_from', fn (Builder $query, string $date) => $query->whereDate('check_out', '>=', $date)),
                // The package splits a value on commas, so both filters put it back together.
                AllowedFilter::callback('search', function (Builder $query, string|array $term) {
                    $term = '%'.implode(',', (array) $term).'%';
                    $query->where(fn (Builder $bookings) => $bookings->whereLike('guest_name', $term)->orWhereLike('guest_email', $term)
                        ->orWhereLike('guest_phone', $term)->orWhereLike('booking_code', $term));
                }),
                AllowedFilter::callback('guest_email', fn (Builder $query, string|array $email) => $query->where('guest_email', strtolower(trim(implode(',', (array) $email))))),
                // Bookings whose transfer proof still needs an answer from staff.
                AllowedFilter::callback('transfer_proof', fn (Builder $query) => $query->where('status', BookingStatus::PENDING)
                    ->whereHas('transferProofs', fn (Builder $proofs) => $proofs->where('status', ProofStatus::Submitted))),
                AllowedFilter::callback('stay_to', fn (Builder $query, string $date) => $query->whereDate('check_in', '<=', $date)),
            )
            ->allowedSorts('check_in', 'created_at')
            ->defaultSort('-check_in')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function asController(ActionRequest $request): AnonymousResourceCollection
    {
        return BookingResource::collection($this->handle($request->integer('per_page', 20)));
    }
}
