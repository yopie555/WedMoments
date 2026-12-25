<?php

namespace App\Http\Controllers;

use App\Enums\PhotoStatus;
use App\Models\Event;
use App\Models\Photo;
use App\Services\GalleryService;
use App\Services\PhotoModerationService;
use App\Services\StorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OwnerGalleryController extends Controller
{
    public function __construct(
        private readonly PhotoModerationService $moderation,
        private readonly GalleryService $gallery,
        private readonly StorageService $storage,
    ) {}

    public function index(Request $request, Event $event): Response
    {
        Gate::authorize('view', $event);
        $event->load('setting');

        $filters = $request->only(['q', 'status', 'hour_bucket', 'template_id', 'date']);

        $query = Photo::query()
            ->with(['template:id,name', 'guestSession:id,guest_name,photo_count,photo_limit,status'])
            ->where('event_id', $event->getKey())
            ->where('status', '!=', PhotoStatus::Deleted->value);

        if (filled($filters['q'] ?? null)) {
            $normalized = Str::of((string) $filters['q'])->squish()->lower()->toString();
            $query->where('guest_name_normalized', 'like', "%{$normalized}%");
        }

        if (filled($filters['status'] ?? null) && $filters['status'] !== 'all') {
            $query->where('status', (string) $filters['status']);
        }

        if (filled($filters['hour_bucket'] ?? null)) {
            $query->where('event_hour_bucket', (string) $filters['hour_bucket']);
        }

        if (filled($filters['date'] ?? null)) {
            $query->where('event_hour_bucket', 'like', ((string) $filters['date']).'%');
        }

        if (filled($filters['template_id'] ?? null)) {
            $query->where('template_id', (int) $filters['template_id']);
        }

        $photos = $query->latest('captured_at')->latest('id')
            ->paginate(24)
            ->withQueryString()
            ->through(fn (Photo $photo) => [
                'id' => $photo->getKey(),
                'guest_name' => $photo->guest_name,
                'guest_session_id' => $photo->guest_session_id,
                'session_quota' => $photo->guestSession
                    ? "{$photo->guestSession->photo_count}/{$photo->guestSession->photo_limit}"
                    : null,
                'status' => $photo->status->value,
                'status_label' => $photo->status->label(),
                'captured_at' => $photo->captured_at?->setTimezone($event->timezone)->format('d M Y H:i'),
                'uploaded_at' => $photo->uploaded_at?->setTimezone($event->timezone)->format('d M Y H:i'),
                'time_source' => $photo->time_source,
                'hour_bucket' => $photo->event_hour_bucket,
                'template_name' => $photo->template?->name,
                'thumb_url' => route('events.owner-gallery.image', [$event, $photo, 'variant' => 'thumb']),
                'full_url' => route('events.owner-gallery.image', [$event, $photo, 'variant' => 'full']),
            ]);

        return Inertia::render('Events/Gallery', [
            'event' => [
                'id' => $event->getKey(),
                'title' => $event->title,
                'slug' => $event->slug,
                'timezone' => $event->timezone,
            ],
            'filters' => $filters,
            'hourBuckets' => $this->gallery->availableHourBuckets($event, false),
            'templates' => $event->templates()->get(['id', 'name']),
            'photos' => $photos,
        ]);
    }

    public function moderate(Request $request, Event $event, Photo $photo): RedirectResponse
    {
        Gate::authorize('view', $event);
        abort_if($photo->event_id !== $event->getKey(), 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in([PhotoStatus::Approved->value, PhotoStatus::Rejected->value, PhotoStatus::Deleted->value])],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->moderation->moderate(
            photo: $photo,
            moderator: $request->user(),
            toStatus: PhotoStatus::from($validated['status']),
            reason: $validated['reason'] ?? null,
            ipAddress: $request->ip(),
        );

        return back()->with('status', 'Photo moderation status updated.');
    }

    public function bulkModerate(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('view', $event);

        $validated = $request->validate([
            'photo_ids' => ['required', 'array', 'min:1', 'max:100'],
            'photo_ids.*' => ['integer'],
            'status' => ['required', Rule::in([PhotoStatus::Approved->value, PhotoStatus::Rejected->value, PhotoStatus::Deleted->value])],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $targetStatus = PhotoStatus::from($validated['status']);
        $photos = Photo::query()
            ->where('event_id', $event->getKey())
            ->whereIn('id', $validated['photo_ids'])
            ->get();

        foreach ($photos as $photo) {
            $this->moderation->moderate(
                photo: $photo,
                moderator: $request->user(),
                toStatus: $targetStatus,
                reason: $validated['reason'] ?? null,
                ipAddress: $request->ip(),
            );
        }

        return back()->with('status', "Updated {$photos->count()} photo(s) to {$targetStatus->label()}.");
    }

    public function image(Request $request, Event $event, Photo $photo): HttpResponse
    {
        Gate::authorize('view', $event);
        abort_if($photo->event_id !== $event->getKey(), 404);

        $variant = $request->query('variant', 'thumb');
        $object = $variant === 'full'
            ? ($photo->framedObject ?? $photo->storageObject)
            : ($photo->thumbnailObject ?? $photo->framedObject ?? $photo->storageObject);

        abort_if($object === null, 404);

        return response($this->storage->getBytes($object), 200, [
            'Content-Type' => $object->mime_type,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
