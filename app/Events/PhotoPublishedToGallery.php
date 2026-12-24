<?php

namespace App\Events;

use App\Models\Event;
use App\Models\Photo;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcasts minimal safe metadata when a photo is published to an event's Live Gallery.
 */
class PhotoPublishedToGallery implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @var array<string, mixed>
     */
    public array $photo;

    public string $eventSlug;

    public function __construct(Event $event, Photo $photo)
    {
        $event->loadMissing('setting');
        $setting = $event->setting;

        $this->eventSlug = $event->slug;
        $this->photo = [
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
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel("event.{$this->eventSlug}.gallery"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'photo.published';
    }
}
