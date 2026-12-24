<?php

namespace App\Policies;

use App\Enums\TenantRole;
use App\Models\Event;
use App\Models\Tenant;
use App\Models\User;

class EventPolicy
{
    public function viewAny(User $user, Tenant $tenant): bool
    {
        return $user->belongsToTenant($tenant);
    }

    public function view(User $user, Event $event): bool
    {
        if ($user->belongsToTenant($event->tenant)) {
            return true;
        }

        return $event->members()->where('user_id', $user->getKey())->exists();
    }

    public function create(User $user, Tenant $tenant): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->belongsToTenant($tenant, TenantRole::TenantAdmin);
    }

    public function update(User $user, Event $event): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->belongsToTenant($event->tenant, TenantRole::TenantAdmin);
    }

    public function delete(User $user, Event $event): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->belongsToTenant($event->tenant, TenantRole::TenantAdmin);
    }
}
