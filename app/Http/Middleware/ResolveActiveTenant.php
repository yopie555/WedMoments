<?php

namespace App\Http\Middleware;

use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the authenticated user's active tenant into the request-scoped TenantContext.
 */
class ResolveActiveTenant
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            $sessionTenantId = $request->session()->get('active_tenant_id');
            $tenant = $this->tenantContext->resolveForUser(
                $user,
                is_numeric($sessionTenantId) ? (int) $sessionTenantId : null,
            );

            if ($tenant !== null) {
                $request->session()->put('active_tenant_id', $tenant->getKey());
            } else {
                $request->session()->forget('active_tenant_id');
            }
        }

        return $next($request);
    }
}
