<?php

namespace Database\Factories;

use App\Enums\GalleryVisibility;
use App\Enums\ModerationMode;
use App\Models\Event;
use App\Models\EventSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventSetting>
 */
class EventSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'photo_limit_per_session' => 10,
            'session_expiry_minutes' => 1440,
            'gallery_visibility' => GalleryVisibility::Public->value,
            'guest_download_enabled' => true,
            'live_gallery_enabled' => true,
            'show_guest_name' => true,
            'show_capture_time' => true,
            'moderation_mode' => ModerationMode::AutoPublish->value,
            'require_frame' => false,
            'require_consent' => true,
        ];
    }
}
