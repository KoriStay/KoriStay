<?php

namespace App\Actions\Access;

use App\Http\Resources\WorkspaceRoleResource;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Lorisleiva\Actions\Concerns\AsAction;

class ListRoles
{
    use AsAction;

    public function asController(Request $request, ?string $role = null): AnonymousResourceCollection|WorkspaceRoleResource
    {
        $query = Role::where('guard_name', 'web')->with('permissions');
        if ($role !== null) {
            return new WorkspaceRoleResource($query->where('ulid', $role)->firstOrFail());
        }

        return WorkspaceRoleResource::collection($query->orderBy('id')->paginate(WorkspaceAccess::pageSize($request))->withQueryString());
    }
}
