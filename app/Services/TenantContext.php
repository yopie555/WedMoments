<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;

/**
 * Holds and resolves the active tenant context for the current authenticated request.
 */
class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->getKey();
    }

    /**
     * Resolve the active tenant for a user from a requested tenant ID (authorized) or default membership.
     */
    public function resolveForUser(User $user, ?int $requestedTenantId = null): ?Tenant
    {
        if ($requestedTenantId !== null) {
            $tenant = Tenant::query()
                ->whereKey($requestedTenantId)
                ->where('status', 'active')
                ->first();

            if ($tenant !== null && $user->belongsToTenant($tenant)) {
                $this->set($tenant);

                return $tenant;
            }

            return null;
        }

        $tenant = $user->tenants()
            ->where('tenants.status', 'active')
            ->orderBy('tenant_members.id')
            ->first();

        $this->set($tenant);

        return $tenant;
    }
}
