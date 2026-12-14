<?php

namespace App\Http\Middleware;

use App\Enums\TenantStatus;
use App\Enums\UserStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function __construct(protected TenantContext $tenantContext) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? $request->user('sanctum');
        $this->tenantContext->setTenant(null);
        $user?->unsetRelation('roles')->unsetRelation('permissions');

        try {
            if ($user && $user->status !== UserStatus::Active) {
                abort(403, 'Your account is not active.');
            }
            if ($request->is('api/erp/*', 'api/public/*') && ($identifier = $request->header('X-Tenant')) !== null) {
                $tenant = Tenant::where('status', TenantStatus::Active)
                    ->where(function ($query) use ($identifier, $request) {
                        $query->where('slug', $identifier);
                        if ($request->is('api/public/*')) {
                            $query->orWhere('custom_domain', $identifier);
                        }
                    })->first();
                if (! $tenant) {
                    abort(403, 'Your organization is not active or unavailable.');
                }
                $this->tenantContext->setTenant($tenant);
            }

            return $next($request);
        } finally {
            $user?->unsetRelation('roles')->unsetRelation('permissions');
            $this->tenantContext->setTenant(null);
        }
    }
}
