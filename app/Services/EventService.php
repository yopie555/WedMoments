<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Enums\GalleryVisibility;
use App\Enums\ModerationMode;
use App\Models\Event;
use App\Models\EventSetting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Manages event creation, settings, lifecycle transitions, and pay-per-event credit charging.
 */
class EventService
{
    public function __construct(
        private readonly QrCodeService $qrCodes,
        private readonly EventCreditService $credits,
        private readonly AuditLogService $auditLogs,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Tenant $tenant, User $actor, array $data, ?string $ipAddress = null): Event
    {
        $subscription = $tenant->activeSubscription()->first();

        return DB::transaction(function () use ($tenant, $actor, $data, $subscription, $ipAddress): Event {
            $slug = $this->generateUniqueSlug($data['slug'] ?? $data['title']);
            $status = EventStatus::from($data['status'] ?? EventStatus::Draft->value);

            $event = Event::query()->create([
                'tenant_id' => $tenant->getKey(),
                'created_by_user_id' => $actor->getKey(),
                'title' => $data['title'],
                'slug' => $slug,
                'subtitle' => $data['subtitle'] ?? null,
                'description' => $data['description'] ?? null,
                'venue_name' => $data['venue_name'] ?? null,
                'city' => filled($data['city'] ?? null) ? trim((string) $data['city']) : $tenant->city,
                'event_date' => $data['event_date'] ?? null,
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
                'timezone' => $data['timezone'] ?? $tenant->default_timezone ?? 'Asia/Jakarta',
                'status' => $status->value,
                'branding' => [
                    'primary_color' => $data['primary_color'] ?? '#b45309',
                    'accent_color' => $data['accent_color'] ?? '#fef3c7',
                    'welcome_message' => $data['welcome_message'] ?? 'Share your favorite moments with us.',
                ],
            ]);

            if ($status === EventStatus::Active) {
                $this->credits->consumeForEvent($event, $actor, $ipAddress);
            }

            $defaultLimit = $subscription?->default_photo_limit_per_session ?? 10;

            EventSetting::query()->create([
                'event_id' => $event->getKey(),
                'photo_limit_per_session' => (int) ($data['photo_limit_per_session'] ?? $defaultLimit),
                'session_expiry_minutes' => (int) ($data['session_expiry_minutes'] ?? 1440),
                'gallery_visibility' => $data['gallery_visibility'] ?? GalleryVisibility::Public->value,
                'guest_download_enabled' => (bool) ($data['guest_download_enabled'] ?? true),
                'live_gallery_enabled' => (bool) ($data['live_gallery_enabled'] ?? true),
                'show_guest_name' => (bool) ($data['show_guest_name'] ?? true),
                'show_capture_time' => (bool) ($data['show_capture_time'] ?? true),
                'moderation_mode' => $data['moderation_mode'] ?? ModerationMode::AutoPublish->value,
                'require_frame' => (bool) ($data['require_frame'] ?? false),
                'require_consent' => (bool) ($data['require_consent'] ?? true),
                'consent_text' => $data['consent_text'] ?? null,
                'access_pin_hash' => filled($data['access_pin'] ?? null)
                    ? Hash::make((string) $data['access_pin'])
                    : null,
                'retention_days' => filled($data['retention_days'] ?? null)
                    ? (int) $data['retention_days']
                    : null,
            ]);

            $this->qrCodes->createForEvent($event);

            $this->auditLogs->record(
                action: 'event.created',
                actor: $actor,
                tenant: $tenant,
                subject: $event,
                metadata: ['slug' => $event->slug, 'timezone' => $event->timezone, 'status' => $status->value],
                ipAddress: $ipAddress,
            );

            return $event->fresh(['setting', 'primaryQrCode']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Event $event, User $actor, array $data, ?string $ipAddress = null): Event
    {
        return DB::transaction(function () use ($event, $actor, $data, $ipAddress): Event {
            $slug = filled($data['slug'] ?? null) && $data['slug'] !== $event->slug
                ? $this->generateUniqueSlug((string) $data['slug'], $event->getKey())
                : $event->slug;

            $branding = array_merge($event->branding ?? [], array_filter([
                'primary_color' => $data['primary_color'] ?? null,
                'accent_color' => $data['accent_color'] ?? null,
                'welcome_message' => $data['welcome_message'] ?? null,
            ], static fn ($value) => $value !== null));

            $targetStatus = EventStatus::from($data['status'] ?? $event->status->value);
            if ($targetStatus === EventStatus::Active && $event->credit_consumed_at === null) {
                $this->credits->consumeForEvent($event, $actor, $ipAddress);
            }

            $event->update([
                'title' => $data['title'],
                'slug' => $slug,
                'subtitle' => $data['subtitle'] ?? null,
                'description' => $data['description'] ?? null,
                'venue_name' => $data['venue_name'] ?? null,
                'city' => filled($data['city'] ?? null) ? trim((string) $data['city']) : null,
                'event_date' => $data['event_date'] ?? null,
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
                'timezone' => $data['timezone'],
                'status' => $targetStatus->value,
                'branding' => $branding,
            ]);

            $settingPayload = [
                'photo_limit_per_session' => (int) ($data['photo_limit_per_session'] ?? 10),
                'session_expiry_minutes' => (int) ($data['session_expiry_minutes'] ?? 1440),
                'gallery_visibility' => $data['gallery_visibility'],
                'guest_download_enabled' => (bool) ($data['guest_download_enabled'] ?? true),
                'live_gallery_enabled' => (bool) ($data['live_gallery_enabled'] ?? true),
                'show_guest_name' => (bool) ($data['show_guest_name'] ?? true),
                'show_capture_time' => (bool) ($data['show_capture_time'] ?? true),
                'moderation_mode' => $data['moderation_mode'],
                'require_frame' => (bool) ($data['require_frame'] ?? false),
                'require_consent' => (bool) ($data['require_consent'] ?? true),
                'consent_text' => $data['consent_text'] ?? null,
                'retention_days' => filled($data['retention_days'] ?? null)
                    ? (int) $data['retention_days']
                    : null,
            ];

            if (! empty($data['clear_access_pin'])) {
                $settingPayload['access_pin_hash'] = null;
            } elseif (filled($data['access_pin'] ?? null)) {
                $settingPayload['access_pin_hash'] = Hash::make((string) $data['access_pin']);
            }

            $event->setting()->updateOrCreate(
                ['event_id' => $event->getKey()],
                $settingPayload,
            );

            $this->auditLogs->record(
                action: 'event.updated',
                actor: $actor,
                tenant: $event->tenant,
                subject: $event,
                metadata: ['status' => $event->status->value, 'timezone' => $event->timezone],
                ipAddress: $ipAddress,
            );

            return $event->fresh(['setting', 'primaryQrCode']);
        });
    }

    public function transitionStatus(Event $event, User $actor, EventStatus $status, ?string $ipAddress = null): Event
    {
        return DB::transaction(function () use ($event, $actor, $status, $ipAddress): Event {
            $previous = $event->status->value;

            if ($status === EventStatus::Active && $event->credit_consumed_at === null) {
                $this->credits->consumeForEvent($event, $actor, $ipAddress);
            }

            $event->update(['status' => $status->value]);

            $this->auditLogs->record(
                action: 'event.status_changed',
                actor: $actor,
                tenant: $event->tenant,
                subject: $event,
                metadata: ['from' => $previous, 'to' => $status->value],
                ipAddress: $ipAddress,
            );

            return $event->fresh(['setting', 'primaryQrCode']);
        });
    }

    private function generateUniqueSlug(string $source, ?int $ignoreEventId = null): string
    {
        $base = Str::slug($source) ?: 'event';
        $slug = $base;
        $suffix = 1;

        while (
            Event::withTrashed()
                ->where('slug', $slug)
                ->when($ignoreEventId !== null, fn ($q) => $q->where('id', '!=', $ignoreEventId))
                ->exists()
        ) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
