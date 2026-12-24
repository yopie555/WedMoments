<?php

namespace App\Services;

use App\Enums\PlanCode;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantRole;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Provisions a new tenant workspace with owner membership and initial plan subscription.
 */
class TenantProvisioningService
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
    ) {}

    public function createForOwner(
        User $owner,
        string $name,
        PlanCode $plan = PlanCode::Starter,
        string $timezone = 'Asia/Jakarta',
        ?string $ipAddress = null,
    ): Tenant {
        return DB::transaction(function () use ($owner, $name, $plan, $timezone, $ipAddress): Tenant {
            $baseSlug = Str::slug($name) ?: 'studio';
            $slug = $baseSlug;
            $suffix = 1;

            while (Tenant::withTrashed()->where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$suffix}";
                $suffix++;
            }

            $tenant = Tenant::query()->create([
                'name' => $name,
                'slug' => $slug,
                'status' => 'active',
                'owner_id' => $owner->getKey(),
                'default_timezone' => $timezone,
                'settings' => [],
            ]);

            $tenant->members()->attach($owner->getKey(), [
                'role' => TenantRole::TenantAdmin->value,
                'permissions' => null,
                'joined_at' => now(),
            ]);

            $defaults = $plan->defaults();

            Subscription::query()->create([
                'tenant_id' => $tenant->getKey(),
                'plan_code' => $plan->value,
                'status' => SubscriptionStatus::Active->value,
                'max_events' => $defaults['max_events'],
                'max_storage_mb' => $defaults['max_storage_mb'],
                'default_photo_limit_per_session' => $defaults['default_photo_limit_per_session'],
                'features' => $defaults['features'],
                'starts_at' => now(),
            ]);

            $this->auditLogs->record(
                action: 'tenant.created',
                actor: $owner,
                tenant: $tenant,
                subject: $tenant,
                metadata: ['plan_code' => $plan->value, 'timezone' => $timezone],
                ipAddress: $ipAddress,
            );

            return $tenant;
        });
    }
}
