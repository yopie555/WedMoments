<?php

namespace App\Services;

use App\Enums\PlanCode;
use App\Enums\SubscriptionStatus;
use App\Models\StorageObject;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Manages SaaS subscription plans, feature flags, and server-side storage quota checks.
 */
class SubscriptionService
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
    ) {}

    public function changePlan(
        Tenant $tenant,
        PlanCode $plan,
        ?User $actor = null,
        ?string $ipAddress = null,
    ): Subscription {
        return DB::transaction(function () use ($tenant, $plan, $actor, $ipAddress): Subscription {
            $defaults = $plan->defaults();

            $subscription = $tenant->activeSubscription()->first();

            if ($subscription === null) {
                $subscription = Subscription::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'plan_code' => $plan->value,
                    'status' => SubscriptionStatus::Active->value,
                    'max_events' => $defaults['max_events'],
                    'max_storage_mb' => $defaults['max_storage_mb'],
                    'default_photo_limit_per_session' => $defaults['default_photo_limit_per_session'],
                    'features' => $defaults['features'],
                    'starts_at' => now(),
                ]);
            } else {
                $subscription->update([
                    'plan_code' => $plan->value,
                    'status' => SubscriptionStatus::Active->value,
                    'max_events' => $defaults['max_events'],
                    'max_storage_mb' => $defaults['max_storage_mb'],
                    'default_photo_limit_per_session' => $defaults['default_photo_limit_per_session'],
                    'features' => $defaults['features'],
                ]);
            }

            $this->auditLogs->record(
                action: 'subscription.plan_changed',
                actor: $actor,
                tenant: $tenant,
                subject: $subscription,
                metadata: ['plan_code' => $plan->value],
                ipAddress: $ipAddress,
            );

            return $subscription->fresh();
        });
    }

    public function usedStorageBytes(Tenant $tenant): int
    {
        return (int) StorageObject::query()
            ->where('tenant_id', $tenant->getKey())
            ->sum('size_bytes');
    }

    public function hasStorageHeadroom(Tenant $tenant, int $incomingBytes): bool
    {
        $subscription = $tenant->activeSubscription()->first();
        if ($subscription === null) {
            return true;
        }

        $maxBytes = $subscription->max_storage_mb * 1024 * 1024;

        return ($this->usedStorageBytes($tenant) + $incomingBytes) <= $maxBytes;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function catalog(): array
    {
        return collect(PlanCode::cases())->map(function (PlanCode $plan): array {
            $defaults = $plan->defaults();

            return [
                'code' => $plan->value,
                'name' => ucfirst($plan->value),
                'max_events' => $defaults['max_events'],
                'max_storage_mb' => $defaults['max_storage_mb'],
                'default_photo_limit_per_session' => $defaults['default_photo_limit_per_session'],
                'features' => $defaults['features'],
            ];
        })->all();
    }
}
