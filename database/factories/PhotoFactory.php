<?php

namespace Database\Factories;

use App\Enums\PhotoStatus;
use App\Models\Event;
use App\Models\GuestSession;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Photo>
 */
class PhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $now = now('Asia/Jakarta');

        return [
            'tenant_id' => fn (array $attrs) => Event::query()->find($attrs['event_id'])?->tenant_id,
            'event_id' => Event::factory(),
            'guest_session_id' => GuestSession::factory(),
            'guest_name' => 'Guest User',
            'guest_name_normalized' => 'guest user',
            'captured_at' => $now->utc(),
            'uploaded_at' => $now->utc(),
            'timezone' => 'Asia/Jakarta',
            'event_hour_bucket' => $now->format('Y-m-d-H'),
            'time_source' => 'upload',
            'status' => PhotoStatus::Approved->value,
        ];
    }
}
