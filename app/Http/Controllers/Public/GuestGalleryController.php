<?php

namespace App\Http\Controllers\Public;

use App\Enums\GalleryVisibility;
use App\Enums\PhotoStatus;
use App\Http\Controllers\Controller;
use App\Models\DownloadLog;
use App\Models\Event;
use App\Models\Photo;
use App\Services\GalleryService;
use App\Services\GuestSessionService;
use App\Services\QrCodeService;
use App\Services\StorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class GuestGalleryController extends Controller
{
    public function __construct(
        private readonly GalleryService $gallery,
        private readonly StorageService $storage,
        private readonly GuestSessionService $sessions,
        private readonly QrCodeService $qrCodes,
    ) {}

    public function index(Request $request, string $slug): InertiaResponse
    {
        $event = Event::query()->with('setting')->where('slug', $slug)->firstOrFail();
        $this->authorizeGalleryAccess($request, $event);

        $requiresPinUnlock = $this->requiresPinUnlock($request, $event);
        $filters = $request->only(['q', 'hour_bucket', 'date']);

        $photos = $requiresPinUnlock
            ? []
            : $this->gallery->publicQuery($event, $filters)
                ->paginate(24)
                ->withQueryString()
                ->through(fn (Photo $photo) => $this->gallery->presentForGuest($event, $photo));

        return Inertia::render('Public/EventGallery', [
            'event' => [
                'title' => $event->title,
                'slug' => $event->slug,
                'subtitle' => $event->subtitle,
                'timezone' => $event->timezone,
                'branding' => [
                    'primary_color' => $event->branding['primary_color'] ?? '#b45309',
                    'accent_color' => $event->branding['accent_color'] ?? '#fef3c7',
                ],
            ],
            'policy' => [
                'gallery_visibility' => $event->setting?->gallery_visibility->value ?? GalleryVisibility::Public->value,
                'guest_download_enabled' => $event->setting?->guest_download_enabled ?? true,
                'live_gallery_enabled' => $event->setting?->live_gallery_enabled ?? true,
                'requires_pin_unlock' => $requiresPinUnlock,
            ],
            'filters' => $filters,
            'hourBuckets' => $requiresPinUnlock ? [] : $this->gallery->availableHourBuckets($event, true),
            'photos' => $photos,
        ]);
    }

    public function slideshow(Request $request, string $slug): InertiaResponse
    {
        $event = Event::query()->with(['setting', 'primaryQrCode'])->where('slug', $slug)->firstOrFail();
        $this->authorizeGalleryAccess($request, $event);

        $requiresPinUnlock = $this->requiresPinUnlock($request, $event);
        $photos = $requiresPinUnlock
            ? []
            : $this->gallery->publicQuery($event, [])
                ->limit(60)
                ->get()
                ->map(fn (Photo $photo) => $this->gallery->presentForGuest($event, $photo));

        $qrTargetUrl = $event->primaryQrCode
            ? route('qr.redirect', $event->primaryQrCode->code)
            : route('events.public.show', $event->slug);

        return Inertia::render('Public/EventSlideshow', [
            'event' => [
                'title' => $event->title,
                'slug' => $event->slug,
                'subtitle' => $event->subtitle,
                'venue_name' => $event->venue_name,
                'city' => $event->city,
                'event_date' => $event->event_date?->format('d M Y'),
                'timezone' => $event->timezone,
                'branding' => [
                    'primary_color' => $event->branding['primary_color'] ?? '#b45309',
                    'accent_color' => $event->branding['accent_color'] ?? '#fef3c7',
                ],
            ],
            'qrSvg' => $this->qrCodes->renderSvg($qrTargetUrl, 160),
            'publicUrl' => $qrTargetUrl,
            'policy' => [
                'live_gallery_enabled' => $event->setting?->live_gallery_enabled ?? true,
                'requires_pin_unlock' => $requiresPinUnlock,
            ],
            'photos' => $photos,
        ]);
    }

    public function unlock(Request $request, string $slug): RedirectResponse
    {
        $event = Event::query()->with('setting')->where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'access_pin' => ['required', 'string', 'max:20'],
        ]);

        $hash = $event->setting?->access_pin_hash;
        if (! filled($hash) || ! Hash::check((string) $validated['access_pin'], (string) $hash)) {
            return back()->withErrors(['access_pin' => 'Invalid event PIN.']);
        }

        $request->session()->put("gallery_pin_unlocked_{$event->getKey()}", true);

        return redirect()->route('events.public.gallery', $event->slug);
    }

    public function feed(Request $request, string $slug): JsonResponse
    {
        $event = Event::query()->with('setting')->where('slug', $slug)->firstOrFail();
        $this->authorizeGalleryAccess($request, $event);
        abort_if($this->requiresPinUnlock($request, $event), 403, 'Gallery PIN required.');

        $afterId = $request->integer('after_id', 0);

        $photos = $this->gallery->publicQuery($event, $request->only(['q', 'hour_bucket', 'date']))
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->limit(24)
            ->get()
            ->map(fn (Photo $photo) => $this->gallery->presentForGuest($event, $photo));

        return response()->json([
            'live_gallery_enabled' => $event->setting?->live_gallery_enabled ?? true,
            'photos' => $photos,
        ]);
    }

    public function thumb(Request $request, string $slug, Photo $photo): Response
    {
        $event = Event::query()->with('setting')->where('slug', $slug)->firstOrFail();
        $this->authorizeApprovedPhoto($request, $event, $photo);

        $object = $photo->thumbnailObject ?? $photo->framedObject ?? $photo->storageObject;
        abort_if($object === null || ! $this->storage->exists($object->disk, $object->object_key), 404);

        return response($this->storage->getBytes($object), 200, [
            'Content-Type' => $object->mime_type,
            'Cache-Control' => $event->setting?->gallery_visibility === GalleryVisibility::Public
                ? 'public, max-age=3600'
                : 'private, max-age=300',
        ]);
    }

    public function view(Request $request, string $slug, Photo $photo): Response
    {
        $event = Event::query()->with('setting')->where('slug', $slug)->firstOrFail();
        $this->authorizeApprovedPhoto($request, $event, $photo);

        $object = $photo->framedObject ?? $photo->storageObject;
        abort_if($object === null || ! $this->storage->exists($object->disk, $object->object_key), 404);

        return response($this->storage->getBytes($object), 200, [
            'Content-Type' => $object->mime_type,
            'Cache-Control' => $event->setting?->gallery_visibility === GalleryVisibility::Public
                ? 'public, max-age=3600'
                : 'private, max-age=300',
        ]);
    }

    public function download(Request $request, string $slug, Photo $photo): Response
    {
        $event = Event::query()->with('setting')->where('slug', $slug)->firstOrFail();
        $this->authorizeApprovedPhoto($request, $event, $photo);

        abort_unless($event->setting?->guest_download_enabled ?? true, 403, 'Guest photo downloads are disabled.');

        $object = $photo->framedObject ?? $photo->storageObject;
        abort_if($object === null || ! $this->storage->exists($object->disk, $object->object_key), 404);

        $guestSession = $this->sessions->resolveFromRequest($request, $event);

        DownloadLog::query()->create([
            'event_id' => $event->getKey(),
            'photo_id' => $photo->getKey(),
            'user_id' => $request->user()?->getKey(),
            'guest_session_id' => $guestSession?->getKey(),
            'download_type' => 'single_photo',
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        $extension = $object->mime_type === 'image/png' ? 'png' : 'jpg';
        $filename = "wedmoments-{$event->slug}-{$photo->getKey()}.{$extension}";

        return response($this->storage->getBytes($object), 200, [
            'Content-Type' => $object->mime_type,
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    private function authorizeGalleryAccess(Request $request, Event $event): void
    {
        $visibility = $event->setting?->gallery_visibility ?? GalleryVisibility::Public;

        if ($visibility === GalleryVisibility::PrivateOwnerStaffOnly) {
            $user = $request->user();
            abort_unless($user !== null && $user->can('view', $event), 403, 'This gallery is private.');
        }
    }

    private function requiresPinUnlock(Request $request, Event $event): bool
    {
        $setting = $event->setting;
        if ($setting === null || $setting->gallery_visibility !== GalleryVisibility::PinProtected) {
            return false;
        }

        if (! $setting->hasAccessPin()) {
            return false;
        }

        $user = $request->user();
        if ($user !== null && $user->can('view', $event)) {
            return false;
        }

        return ! $request->session()->get("gallery_pin_unlocked_{$event->getKey()}", false);
    }

    private function authorizeApprovedPhoto(Request $request, Event $event, Photo $photo): void
    {
        $this->authorizeGalleryAccess($request, $event);
        abort_if($this->requiresPinUnlock($request, $event), 403, 'Gallery PIN required.');

        abort_if(
            $photo->event_id !== $event->getKey()
            || $photo->status !== PhotoStatus::Approved,
            404,
        );
    }
}
