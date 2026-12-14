<?php

namespace App\Actions\Unit;

use App\Http\Resources\UnitResource;
use App\Support\PropertyVisibility;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ListUnits
{
    use AsAction;

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'filter.property_id' => ['sometimes', 'ulid'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function handle(int $perPage = 20, ?string $property = null): LengthAwarePaginator
    {
        return PropertyVisibility::current()->units()
            ->when($property, fn ($q) => $q->whereHas('property', fn ($locations) => $locations->where('ulid', $property)))
            ->with('property:id,ulid')->orderBy('id')->paginate($perPage);
    }

    public function asController(ActionRequest $request): AnonymousResourceCollection
    {
        return UnitResource::collection($this->handle($request->integer('per_page', 20), $request->input('filter.property_id')));
    }
}
