<?php

namespace App\Actions\Access;

use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\Permission\Models\Permission;

class ListPermissions
{
    use AsAction;

    public function asController(): JsonResponse
    {
        return response()->json(['data' => Permission::where('guard_name', 'web')
            ->whereIn('name', PermissionCatalog::NAMES)->orderBy('name')->pluck('name')]);
    }
}
