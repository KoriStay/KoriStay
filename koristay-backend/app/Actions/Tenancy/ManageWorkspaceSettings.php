<?php

namespace App\Actions\Tenancy;

use App\Actions\Access\WorkspaceAccess;
use App\Actions\Admin\TenantProfile;
use App\Http\Resources\WorkspaceSettingsResource;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class ManageWorkspaceSettings
{
    use AsAction;

    /**
     * The slug addresses the website, amounts are stored without a currency and the time zone follows the villa's location.
     * Those stay with the platform administrator.
     */
    private const EDITABLE = ['name', 'email', 'phone'];

    public function asController(Request $request, TenantContext $context): WorkspaceSettingsResource
    {
        if ($request->isMethod('get')) {
            return new WorkspaceSettingsResource($context->get());
        }
        WorkspaceAccess::only($request, self::EDITABLE);

        return WorkspaceAccess::change($request, 'settings.update', function (WorkspaceAccess $access) use ($request) {
            // The profile applies to every property, so staff limited to some of them cannot change it.
            abort_unless($access->visibility()->all(), 403);

            $data = $request->validate(Arr::only(TenantProfile::rules($access->tenant), self::EDITABLE));
            if (! $data) {
                throw ValidationException::withMessages(['settings' => ['Provide at least one field.']]);
            }
            $access->tenant->update($data);
            if ($access->tenant->wasChanged()) {
                $access->record('tenant.updated', $access->tenant, ['fields' => array_keys($access->tenant->getChanges())],
                    old: $access->tenant->getPrevious(), new: $access->tenant->getChanges());
            }

            return new WorkspaceSettingsResource($access->tenant);
        });
    }
}
