<?php

namespace App\Actions\Admin;

use App\Models\Tenant;
use App\Support\EmailText;
use Illuminate\Validation\Rule;

class TenantProfile
{
    public static function rules(?Tenant $tenant = null): array
    {
        $required = $tenant ? ['sometimes', 'required'] : ['required'];
        $slug = Rule::unique('tenants', 'slug');
        if ($tenant) {
            $slug->ignore($tenant);
        }

        return [
            'name' => [...$required, 'string', 'max:255', EmailText::NO_WEB_ADDRESS],
            'slug' => [...$required, 'string', 'max:100', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/D',
                Rule::notIn(['admin', 'auth', 'login', 'logout', 'api', 'workspaces', 'register', 'invitations', 'public', 'erp']), $slug],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'country_code' => ['sometimes', 'nullable', 'regex:/^[A-Z]{2}$/D'],
            'currency_code' => ['sometimes', 'required', 'regex:/^[A-Z]{3}$/D'],
            'timezone' => ['sometimes', 'required', 'timezone:all'],
            'locale' => ['sometimes', 'required', 'string', 'max:10', 'regex:/^[a-z]{2,3}([-_][A-Z]{2})?$/D'],
            'status' => ['missing'],
            'plan' => ['missing'],
            'is_trial' => ['missing'],
            'plan_ends_on' => ['missing'],
            'tenant_id' => ['missing'],
            'is_super_admin' => ['missing'],
            'owner_id' => ['missing'],
        ];
    }
}
