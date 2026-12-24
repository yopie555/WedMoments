<?php

namespace Database\Factories;

use App\Enums\GuestSessionStatus;
use App\Models\Event;
use App\Models\GuestSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuestSession>
 */
class GuestSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->name();

        return [
            'event_id' => Event::factory(),
            'guest_name' => $name,
            'guest_name_normalized' => strtolower($name),
            'session_token_hash' => hash('sha256', bin2hex(random_bytes(32))),
            'photo_limit' => 10,
            'photo_count' => 0,
            'status' => GuestSessionStatus::Active->value,
            'consent_accepted_at' => now(),
            'started_at' => now(),
            'last_activity_at' => now(),
            'expires_at' => now()->addHours(24),
        ];
    }
}
