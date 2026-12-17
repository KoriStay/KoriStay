<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantTakesGuests
{
    public function __construct(protected TenantContext $tenantContext) {}

    /**
     * Closes the public side of a workspace whose plan has ended. Guests get the same answer as for an inactive
     * workspace, so the website does not reveal that the villa stopped paying.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($this->tenantContext->get()->planEnded(), 403, 'Your organization is not active or unavailable.');

        return $next($request);
    }
}
