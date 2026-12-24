<?php

namespace Database\Factories;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->words(3, true).' Wedding';

        return [
            'tenant_id' => Tenant::factory(),
            'created_by_user_id' => User::factory(),
            'title' => $title,
            'slug' => Str::slug($title).'-'.fake()->unique()->numberBetween(100, 9999),
            'subtitle' => fake()->firstName().' & '.fake()->firstName(),
            'venue_name' => fake()->company().' Ballroom',
            'event_date' => now()->addWeeks(2)->toDateString(),
            'timezone' => 'Asia/Jakarta',
            'status' => EventStatus::Active->value,
            'branding' => [
                'primary_color' => '#b45309',
                'accent_color' => '#fef3c7',
                'welcome_message' => 'Share your favorite moments with us.',
            ],
        ];
    }
}
