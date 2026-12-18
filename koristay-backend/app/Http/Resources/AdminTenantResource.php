<?php

namespace App\Http\Resources;

use App\Actions\Admin\TenantAdministration;
use App\Models\Tenant;
use App\Support\PlanUsage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Tenant */
class AdminTenantResource extends JsonResource
{
    public static function fromTenant(Tenant $tenant): self
    {
        return new self(TenantAdministration::query()->withTrashed()->findOrFail($tenant->id));
    }

    public function toArray(Request $request): array
    {
        $owner = $this->memberships->first()?->user;
        $invitation = $this->invitations->first();

        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'slug' => $this->slug,
            'subdomain' => $this->subdomain,
            'status' => $this->status->value,
            'email' => $this->email,
            'phone' => $this->phone,
            'country_code' => $this->country_code,
            'currency_code' => $this->currency_code,
            'timezone' => $this->timezone,
            'locale' => $this->locale,
            'plan' => PlanUsage::describe($this->resource, PlanUsage::of($this->resource)),
            'owner' => $owner ? ['id' => $owner->ulid, 'name' => $owner->name, 'email' => $owner->email] : null,
            'owner_invitation' => $invitation ? [
                'id' => $invitation->ulid, 'email' => $invitation->email,
                'expires_at' => $invitation->expires_at,
                'status' => $invitation->expires_at->isFuture() ? 'pending' : 'expired',
            ] : null,
            'created_at' => $this->created_at,
            'archived_at' => $this->deleted_at,
        ];
    }
}
