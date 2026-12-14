<?php

namespace App\Actions\Access;

use App\Http\Resources\WorkspaceRoleResource;
use App\Models\Role;
use App\Models\TenantInvitation;
use App\Support\PermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\Permission\Models\Permission;

class ManageRole
{
    use AsAction;

    public function asController(Request $request, ?string $role = null): WorkspaceRoleResource|Response
    {
        $delete = $request->isMethod('delete');
        $ability = $delete ? 'roles.delete' : ($role ? 'roles.update' : 'roles.create');
        WorkspaceAccess::only($request, $delete ? [] : ['name', 'description', 'permissions']);

        return WorkspaceAccess::change($request, $ability, function (WorkspaceAccess $access) use ($request, $role, $delete) {
            $model = $role ? Role::where('guard_name', 'web')->where('ulid', $role)->with('permissions')->firstOrFail() : new Role(['description' => null, 'guard_name' => 'web']);
            $before = $role ? ['name' => $model->name, 'permissions' => $model->permissions->pluck('name')->sort()->values()->all()] : [];
            if ($role) {
                $access->checkRoles([$model]);
                $assigned = DB::table('model_has_roles')->where('tenant_id', $access->tenant->id)->where('role_id', $model->id)->exists();
                $invitations = TenantInvitation::where('role_id', $model->id);
                if ($delete) {
                    // Keep the foreign key and history of previously issued invitations intact.
                    abort_if($assigned || $invitations->exists(), 409, 'Role is assigned or referenced by an invitation.');
                    $access->record('role.deleted', $model, old: $before);
                    $model->delete();

                    return response()->noContent();
                }
                if (! $access->full()) {
                    abort_if($assigned || $invitations->whereNull('accepted_at')->whereNull('revoked_at')->exists(), 403);
                }
            }

            $data = $request->validate([
                'name' => [...($role ? ['sometimes'] : []), 'required', 'string', 'max:100', 'regex:/^[\pL\pN][\pL\pN _-]*$/uD'],
                'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
                'permissions' => [$role ? 'sometimes' : 'present', 'array', 'list', 'max:100'],
                'permissions.*' => ['string', 'distinct', Rule::in(PermissionCatalog::NAMES)],
            ]);
            if (! $data) {
                throw ValidationException::withMessages(['role' => ['Provide at least one field.']]);
            }
            if (isset($data['name'])) {
                $name = mb_strtolower($data['name']);
                if (in_array(str_replace([' ', '-', '_'], '', $name), ['owner', 'superadmin'], true)
                    || Role::whereRaw('lower(name) = ?', [$name])->when($role, fn ($q) => $q->whereKeyNot($model->id))->exists()) {
                    throw ValidationException::withMessages(['name' => ['This role name is unavailable.']]);
                }
            }
            $permissions = null;
            if (isset($data['permissions'])) {
                $access->ensureGrantable($data['permissions']);
                $permissions = Permission::where('guard_name', 'web')->whereIn('name', $data['permissions'])->get();
                if ($permissions->count() !== count($data['permissions'])) {
                    throw ValidationException::withMessages(['permissions' => ['Permission unavailable.']]);
                }
            }
            $model->fill($request->only(['name', 'description']))->save();
            if ($permissions !== null) {
                $model->syncPermissions($permissions);
            }
            $model->load('permissions');
            $after = ['name' => $model->name, 'permissions' => $model->permissions->pluck('name')->sort()->values()->all()];
            $access->record($role ? 'role.updated' : 'role.created', $model, ['fields' => array_keys($data)], old: $before, new: $after);

            return new WorkspaceRoleResource($model);
        });
    }
}
