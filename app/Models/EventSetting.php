<?php

namespace App\Models;

use App\Enums\GalleryVisibility;
use App\Enums\ModerationMode;
use Database\Factories\EventSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'event_id',
    'photo_limit_per_session',
    'session_expiry_minutes',
    'gallery_visibility',
    'guest_download_enabled',
    'live_gallery_enabled',
    'show_guest_name',
    'show_capture_time',
    'moderation_mode',
    'require_frame',
    'require_consent',
    'consent_text',
    'access_pin_hash',
    'retention_days',
])]
#[Hidden(['access_pin_hash'])]
class EventSetting extends Model
{
    /** @use HasFactory<EventSettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'photo_limit_per_session' => 'integer',
            'session_expiry_minutes' => 'integer',
            'gallery_visibility' => GalleryVisibility::class,
            'guest_download_enabled' => 'boolean',
            'live_gallery_enabled' => 'boolean',
            'show_guest_name' => 'boolean',
            'show_capture_time' => 'boolean',
            'moderation_mode' => ModerationMode::class,
            'require_frame' => 'boolean',
            'require_consent' => 'boolean',
            'retention_days' => 'integer',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function hasAccessPin(): bool
    {
        return filled($this->access_pin_hash);
    }
}
