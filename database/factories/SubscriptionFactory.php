<?php

namespace Database\Factories;

use App\Enums\PlanCode;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $defaults = PlanCode::Starter->defaults();

        return [
            'tenant_id' => Tenant::factory(),
            'plan_code' => PlanCode::Starter->value,
            'status' => SubscriptionStatus::Active->value,
            'max_events' => $defaults['max_events'],
            'max_storage_mb' => $defaults['max_storage_mb'],
            'default_photo_limit_per_session' => $defaults['default_photo_limit_per_session'],
            'features' => $defaults['features'],
            'starts_at' => now(),
        ];
    }
}
