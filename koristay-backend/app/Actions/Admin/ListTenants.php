<?php

namespace App\Actions\Admin;

use App\Enums\TenantStatus;
use App\Http\Resources\AdminTenantResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ListTenants
{
    use AsAction;

    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(TenantStatus::class)],
            'search' => ['sometimes', 'required', 'string', 'max:100'],
            'archived' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function asController(ActionRequest $request): AnonymousResourceCollection
    {
        $query = TenantAdministration::query();
        if ($request->boolean('archived')) {
            $query->onlyTrashed();
        }
        if ($status = $request->validated('status')) {
            $query->where('status', $status);
        }
        if ($request->filled('search')) {
            $term = '%'.$request->validated('search').'%';
            $query->where(fn ($q) => $q->whereLike('name', $term)->orWhereLike('slug', $term));
        }

        return AdminTenantResource::collection($query->orderBy('id')->paginate($request->integer('per_page', 20))->withQueryString());
    }
}
