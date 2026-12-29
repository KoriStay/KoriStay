<?php

namespace App\Actions\Admin;

use App\Enums\WebsiteDomainStatus;
use App\Http\Resources\AdminDomainResource;
use App\Models\Scopes\TenantScope;
use App\Models\WebsiteDomain;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ListDomains
{
    use AsAction;

    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(WebsiteDomainStatus::class)],
            'search' => ['sometimes', 'required', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function asController(ActionRequest $request): AnonymousResourceCollection
    {
        $query = self::query();
        if ($status = $request->validated('status')) {
            $query->where('status', $status);
        }
        if ($request->filled('search')) {
            $term = '%'.$request->validated('search').'%';
            $query->where(fn (Builder $q) => $q->whereLike('host', $term)
                ->orWhereHas('tenant', fn (Builder $tenant) => $tenant->withTrashed()->where(fn (Builder $t) => $t->whereLike('name', $term)->orWhereLike('slug', $term))));
        }

        return AdminDomainResource::collection($query->orderBy('id')->paginate($request->integer('per_page', 20))->withQueryString());
    }

    /** Domains of every workspace, also archived ones, because those keep their claim. */
    public static function query(): Builder
    {
        return WebsiteDomain::withoutGlobalScope(TenantScope::class)->with(['tenant' => fn ($tenant) => $tenant->withTrashed()]);
    }
}
