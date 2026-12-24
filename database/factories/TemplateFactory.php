<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\Template;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Template>
 */
class TemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (array $attrs) => Event::query()->find($attrs['event_id'])?->tenant_id,
            'event_id' => Event::factory(),
            'name' => fake()->words(2, true).' Frame',
            'description' => 'Custom event overlay frame',
            'config' => ['primary_color' => '#b45309', 'accent_color' => '#fef3c7'],
            'is_published' => true,
            'is_default' => false,
            'sort_order' => 1,
        ];
    }
}
