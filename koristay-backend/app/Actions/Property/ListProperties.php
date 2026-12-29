<?php

namespace App\Actions\Property;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Http\Resources\PropertyResource;
use App\Support\PropertyVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\Concerns\AsAction;

class ListProperties
{
    use AsAction;

    public function asController(Request $request, ?string $property = null): AnonymousResourceCollection|PropertyResource
    {
        $query = PropertyVisibility::current()->properties()->with('amenityList');
        if ($property !== null) {
            return new PropertyResource($query->where('ulid', $property)->firstOrFail());
        }

        $data = $request->validate([
            'status' => ['sometimes', Rule::enum(PropertyStatus::class)],
            'type' => ['sometimes', Rule::enum(PropertyType::class)],
            'search' => ['sometimes', 'required', 'string', 'max:100'],
        ]);
        foreach (['type', 'status'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }
        if (isset($data['search'])) {
            $term = '%'.$data['search'].'%';
            $query->where(fn ($q) => $q->whereLike('name', $term)->orWhereLike('code', $term)->orWhereLike('slug', $term));
        }

        return PropertyResource::collection($query->orderBy('id')->paginate(WorkspaceAccess::pageSize($request))->withQueryString());
    }
}
