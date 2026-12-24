<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\QrCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QrCode>
 */
class QrCodeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'code' => bin2hex(random_bytes(5)),
            'label' => 'Primary Event QR',
            'is_active' => true,
            'scan_count' => 0,
        ];
    }
}
