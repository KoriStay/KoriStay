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
            'filter.is_published' => ['sometimes', 'boolean'],
            'search' => ['sometimes', 'required', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function handle(int $perPage = 20, ?string $property = null, ?string $search = null, ?bool $published = null): LengthAwarePaginator
    {
        return PropertyVisibility::current()->units()
            ->when($property, fn ($q) => $q->whereHas('property', fn ($locations) => $locations->where('ulid', $property)))
            ->when($search !== null, fn ($q) => $q->where(fn ($units) => $units->whereLike('name', '%'.$search.'%')->orWhereLike('slug', '%'.$search.'%')))
            ->when($published !== null, fn ($q) => $q->where('is_published', $published))
            ->with(['property:id,ulid', 'photos.property:id,ulid', 'amenityList'])->orderBy('id')->paginate($perPage)->withQueryString();
    }

    public function asController(ActionRequest $request): AnonymousResourceCollection
    {
        return UnitResource::collection($this->handle(
            $request->integer('per_page', 20),
            $request->input('filter.property_id'),
            $request->input('search'),
            $request->has('filter.is_published') ? $request->boolean('filter.is_published') : null,
        ));
    }
}
