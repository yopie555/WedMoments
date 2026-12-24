<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures the authenticated user has access to the active or route-bound tenant.
 */
class EnsureTenantAccess
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->status !== 'active') {
            abort(403, 'Active account required.');
        }

        $routeTenant = $request->route('tenant');

        if ($routeTenant instanceof Tenant) {
            if (! $user->belongsToTenant($routeTenant)) {
                abort(403, 'You do not have access to this workspace.');
            }

            $this->tenantContext->set($routeTenant);

            return $next($request);
        }

        if ($this->tenantContext->get() === null && ! $user->isSuperAdmin()) {
            abort(403, 'No active tenant workspace available.');
        }

        return $next($request);
    }
}
