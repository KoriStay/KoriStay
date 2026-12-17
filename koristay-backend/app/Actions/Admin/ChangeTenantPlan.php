<?php

namespace App\Actions\Admin;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\TenantPlan;
use App\Enums\TenantStatus;
use App\Http\Resources\AdminTenantResource;
use App\Models\ActivityLog;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class ChangeTenantPlan
{
    use AsAction;

    /**
     * Villas pay for their plan outside KoriStay for now, so the platform records what was agreed. A workspace that
     * already has more than the new plan allows keeps all of it and only cannot add more.
     */
    public function asController(Request $request, string $tenant): AdminTenantResource
    {
        WorkspaceAccess::only($request, ['plan', 'is_trial', 'ends_on']);
        $data = $request->validate([
            'plan' => ['required', Rule::enum(TenantPlan::class)],
            'is_trial' => ['required', 'boolean'],
            // The last day the plan works, in the time zone of the workspace.
            'ends_on' => ['present', 'nullable', 'date_format:Y-m-d'],
        ]);

        $updated = TenantAdministration::locked($tenant, function (Tenant $workspace) use ($request, $data) {
            // A workspace still waiting for its owner gets this date when the owner joins.
            if ($request->boolean('is_trial') && $data['ends_on'] === null && $workspace->status !== TenantStatus::PendingActivation) {
                throw ValidationException::withMessages(['ends_on' => ['A trial needs an end date.']]);
            }

            $before = $this->state($workspace);
            $workspace->forceFill(['plan' => $data['plan'], 'is_trial' => $request->boolean('is_trial'), 'plan_ends_on' => $data['ends_on']])->save();
            $after = $this->state($workspace);
            if ($after !== $before) {
                ActivityLog::record('tenant.plan_changed', $request->user(), $workspace, $workspace->id,
                    old: array_diff_assoc($before, $after), new: array_diff_assoc($after, $before));
            }
        });

        return AdminTenantResource::fromTenant($updated);
    }

    /**
     * @return array{plan: string, is_trial: bool, plan_ends_on: ?string}
     */
    private function state(Tenant $tenant): array
    {
        return ['plan' => $tenant->plan->value, 'is_trial' => $tenant->is_trial, 'plan_ends_on' => $tenant->plan_ends_on?->toDateString()];
    }
}
