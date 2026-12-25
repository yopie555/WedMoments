<?php

namespace App\Http\Requests\Events;

use App\Enums\EventStatus;
use App\Enums\GalleryVisibility;
use App\Enums\ModerationMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('event');

        return $event !== null && ($this->user()?->can('update', $event) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:140', 'alpha_dash'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'venue_name' => ['nullable', 'string', 'max:160'],
            'city' => ['nullable', 'string', 'max:120'],
            'event_date' => ['nullable', 'date'],
            'timezone' => ['required', 'string', 'timezone'],
            'status' => ['required', Rule::enum(EventStatus::class)],
            'primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'welcome_message' => ['nullable', 'string', 'max:500'],
            'photo_limit_per_session' => ['required', 'integer', 'min:1', 'max:100'],
            'session_expiry_minutes' => ['required', 'integer', 'min:30', 'max:10080'],
            'gallery_visibility' => ['required', Rule::enum(GalleryVisibility::class)],
            'guest_download_enabled' => ['required', 'boolean'],
            'live_gallery_enabled' => ['required', 'boolean'],
            'show_guest_name' => ['required', 'boolean'],
            'show_capture_time' => ['required', 'boolean'],
            'moderation_mode' => ['required', Rule::enum(ModerationMode::class)],
            'require_frame' => ['required', 'boolean'],
            'require_consent' => ['required', 'boolean'],
            'consent_text' => ['nullable', 'string', 'max:1000'],
            'access_pin' => ['nullable', 'string', 'min:4', 'max:12'],
            'clear_access_pin' => ['nullable', 'boolean'],
            'retention_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ];
    }
}
