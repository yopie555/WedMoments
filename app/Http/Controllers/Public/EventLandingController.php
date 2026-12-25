<?php

namespace App\Http\Controllers\Public;

use App\Enums\GalleryVisibility;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\QrCode;
use App\Services\GuestSessionService;
use App\Services\QrCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class EventLandingController extends Controller
{
    public function __construct(
        private readonly QrCodeService $qrCodes,
        private readonly GuestSessionService $sessions,
    ) {}

    public function show(Request $request, string $slug): Response
    {
        $event = Event::query()
            ->with(['setting', 'tenant'])
            ->where('slug', $slug)
            ->firstOrFail();

        $setting = $event->setting;
        $galleryVisibleToGuests = $setting !== null
            && $setting->gallery_visibility !== GalleryVisibility::PrivateOwnerStaffOnly;

        $guestSession = $this->sessions->resolveFromRequest($request, $event);
        $sessionPhotos = $guestSession !== null
            ? $guestSession->photos()
                ->whereIn('status', ['approved', 'pending'])
                ->latest('id')
                ->limit(30)
                ->get()
                ->map(fn ($photo) => [
                    'id' => $photo->getKey(),
                    'guest_name' => $photo->guest_name,
                    'status' => $photo->status->value,
                    'captured_at' => $photo->captured_at?->setTimezone($event->timezone)->format('H:i'),
                    'thumb_url' => route('events.public.session-photo.thumb', [$event->slug, $photo->getKey()]),
                ])
            : [];

        return Inertia::render('Public/EventLanding', [
            'event' => [
                'title' => $event->title,
                'slug' => $event->slug,
                'subtitle' => $event->subtitle,
                'description' => $event->description,
                'venue_name' => $event->venue_name,
                'event_date' => $event->event_date?->toDateString(),
                'timezone' => $event->timezone,
                'status' => $event->status->value,
                'is_accepting_guests' => $event->isAcceptingGuests(),
                'branding' => [
                    'primary_color' => $event->branding['primary_color'] ?? '#b45309',
                    'accent_color' => $event->branding['accent_color'] ?? '#fef3c7',
                    'welcome_message' => $event->branding['welcome_message'] ?? 'Share your favorite moments with us.',
                ],
            ],
            'guestPolicy' => [
                'photo_limit_per_session' => $setting?->photo_limit_per_session ?? 10,
                'gallery_accessible' => $galleryVisibleToGuests,
                'gallery_visibility' => $setting?->gallery_visibility->value ?? GalleryVisibility::Public->value,
                'guest_download_enabled' => $setting?->guest_download_enabled ?? true,
                'live_gallery_enabled' => $setting?->live_gallery_enabled ?? true,
                'require_consent' => $setting?->require_consent ?? true,
                'consent_text' => $setting?->consent_text,
                'requires_access_pin' => $setting?->hasAccessPin() ?? false,
                'require_frame' => $setting?->require_frame ?? false,
            ],
            'guestSession' => $guestSession ? $this->sessions->present($guestSession) : null,
            'sessionPhotos' => $sessionPhotos,
            'templates' => $event->templates()
                ->with('overlayObject:id,width,height')
                ->where('is_published', true)
                ->orderByDesc('is_default')
                ->orderBy('sort_order')
                ->get()
                ->map(fn ($template) => [
                    'id' => $template->getKey(),
                    'name' => $template->name,
                    'is_default' => $template->is_default,
                    'width' => $template->overlayObject?->width ?? (int) ($template->config['width'] ?? 1080),
                    'height' => $template->overlayObject?->height ?? (int) ($template->config['height'] ?? 1080),
                    'watermark_slot' => $template->config['watermark_slot'] ?? 'none',
                    'overlay_url' => route('events.public.templates.overlay', [$event->slug, $template->getKey()]),
                ]),
            'watermark' => ($event->tenant?->hasActiveWatermark()) ? [
                'url' => route('events.public.watermark', $event->slug).'?v='.($event->tenant->updated_at?->timestamp ?? 1),
                ...$event->tenant->watermarkConfig(),
            ] : null,
        ]);
    }

    public function watermarkImage(string $slug): HttpResponse
    {
        $event = Event::query()->with('tenant')->where('slug', $slug)->firstOrFail();
        $tenant = $event->tenant;

        abort_if(
            $tenant === null
            || blank($tenant->watermark_path)
            || blank($tenant->watermark_disk)
            || ! Storage::disk($tenant->watermark_disk)->exists($tenant->watermark_path),
            404,
        );

        return response((string) Storage::disk($tenant->watermark_disk)->get($tenant->watermark_path), 200, [
            'Content-Type' => $tenant->watermark_mime ?: 'image/png',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function qrRedirect(string $code): RedirectResponse
    {
        $qrCode = QrCode::query()
            ->with('event')
            ->where('code', $code)
            ->where('is_active', true)
            ->firstOrFail();

        abort_if($qrCode->event === null, 404);

        $this->qrCodes->recordScan($qrCode);

        return redirect()->route('events.public.show', $qrCode->event->slug);
    }
}
