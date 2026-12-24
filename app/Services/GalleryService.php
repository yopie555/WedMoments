<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Models\Event;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Queries and formats event gallery photos with strict event isolation and privacy controls.
 */
class GalleryService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function publicQuery(Event $event, array $filters = []): Builder
    {
        $query = Photo::query()
            ->where('event_id', $event->getKey())
            ->where('status', PhotoStatus::Approved->value);

        if (filled($filters['q'] ?? null)) {
            $normalized = Str::of((string) $filters['q'])->squish()->lower()->toString();
            $query->where('guest_name_normalized', 'like', "%{$normalized}%");
        }

        if (filled($filters['hour_bucket'] ?? null)) {
            $query->where('event_hour_bucket', (string) $filters['hour_bucket']);
        }

        if (filled($filters['date'] ?? null)) {
            $query->where('event_hour_bucket', 'like', ((string) $filters['date']).'%');
        }

        return $query->latest('captured_at')->latest('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function presentForGuest(Event $event, Photo $photo): array
    {
        $setting = $event->setting;

        return [
            'id' => $photo->getKey(),
            'guest_name' => ($setting?->show_guest_name ?? true) ? $photo->guest_name : 'Event Guest',
            'captured_at' => ($setting?->show_capture_time ?? true)
                ? $photo->captured_at?->setTimezone($event->timezone)->format('d M Y H:i')
                : null,
            'hour_bucket' => $photo->event_hour_bucket,
            'caption' => $photo->caption,
            'thumb_url' => route('events.public.gallery.thumb', [$event->slug, $photo->getKey()]),
            'view_url' => route('events.public.gallery.view', [$event->slug, $photo->getKey()]),
            'download_url' => ($setting?->guest_download_enabled ?? true)
                ? route('events.public.gallery.download', [$event->slug, $photo->getKey()])
                : null,
        ];
    }

    /**
     * Available hourly buckets for timeline navigation in the event's timezone.
     *
     * @return array<int, string>
     */
    public function availableHourBuckets(Event $event, bool $approvedOnly = true): array
    {
        return Photo::query()
            ->where('event_id', $event->getKey())
            ->when($approvedOnly, fn (Builder $q) => $q->where('status', PhotoStatus::Approved->value))
            ->select('event_hour_bucket')
            ->distinct()
            ->orderByDesc('event_hour_bucket')
            ->pluck('event_hour_bucket')
            ->all();
    }
}
