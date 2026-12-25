<?php

namespace App\Http\Requests\Events;

use App\Enums\EventStatus;
use App\Enums\GalleryVisibility;
use App\Enums\ModerationMode;
use App\Models\Event;
use App\Services\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tenant = app(TenantContext::class)->get();

        return $tenant !== null && ($this->user()?->can('create', [Event::class, $tenant]) ?? false);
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
            'status' => ['nullable', Rule::enum(EventStatus::class)],
            'primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'welcome_message' => ['nullable', 'string', 'max:500'],
            'photo_limit_per_session' => ['nullable', 'integer', 'min:1', 'max:100'],
            'session_expiry_minutes' => ['nullable', 'integer', 'min:30', 'max:10080'],
            'gallery_visibility' => ['nullable', Rule::enum(GalleryVisibility::class)],
            'guest_download_enabled' => ['nullable', 'boolean'],
            'live_gallery_enabled' => ['nullable', 'boolean'],
            'show_guest_name' => ['nullable', 'boolean'],
            'show_capture_time' => ['nullable', 'boolean'],
            'moderation_mode' => ['nullable', Rule::enum(ModerationMode::class)],
            'require_frame' => ['nullable', 'boolean'],
            'require_consent' => ['nullable', 'boolean'],
            'consent_text' => ['nullable', 'string', 'max:1000'],
            'access_pin' => ['nullable', 'string', 'min:4', 'max:12'],
            'retention_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ];
    }
}
