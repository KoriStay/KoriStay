<?php

namespace App\Http\Middleware;

use App\Enums\PropertyAccess;
use App\Enums\TenantMemberStatus;
use App\Models\ActivityLog;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserBelongsToTenant
{
    public function __construct(protected TenantContext $tenantContext) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($this->tenantContext->id() && $user, 403);

        abort_unless($user->hasVerifiedEmail(), 403, 'Verify your email first.');

        if ($user->is_super_admin) {
            ActivityLog::forceCreate(['user_id' => $user->id, 'event' => 'admin.tenant_accessed']);
        } else {
            $membership = $user->memberships()->where('status', TenantMemberStatus::Active)->first();
            abort_unless($membership, 403, 'You are not a member of this tenant.');
            // Existing unit and booking tables have no property_id yet.
            if ($request->is('api/erp/units*', 'api/erp/bookings*') && ! $membership->is_owner && $membership->property_access !== PropertyAccess::All) {
                abort(403, 'Workspace-wide property access required.');
            }
            $request->attributes->set('membership', $membership);
        }

        return $next($request);
    }
}
