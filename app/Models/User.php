<?php

namespace App\Models;

use App\Enums\TenantRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'is_super_admin', 'status', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * Tenants this user belongs to via membership records.
     */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_members')
            ->using(TenantMember::class)
            ->withPivot(['role', 'permissions', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * Direct tenant membership rows for this user.
     */
    public function tenantMemberships(): HasMany
    {
        return $this->hasMany(TenantMember::class);
    }

    /**
     * Tenants directly owned by this user.
     */
    public function ownedTenants(): HasMany
    {
        return $this->hasMany(Tenant::class, 'owner_id');
    }

    /**
     * Determine whether the user holds Platform Super Admin privileges.
     */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin && $this->status === 'active';
    }

    /**
     * Check whether the user belongs to a given tenant (optionally with a specific role).
     */
    public function belongsToTenant(Tenant $tenant, ?TenantRole $role = null): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $query = $this->tenantMemberships()->where('tenant_id', $tenant->getKey());

        if ($role !== null) {
            $query->where('role', $role->value);
        }

        return $query->exists();
    }

    /**
     * Get the user's role within the specified tenant, if any.
     */
    public function roleInTenant(Tenant $tenant): ?TenantRole
    {
        $membership = $this->tenantMemberships()
            ->where('tenant_id', $tenant->getKey())
            ->first();

        return $membership?->role;
    }
}
