<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\GalleryVisibility;
use App\Enums\ModerationMode;
use App\Http\Requests\Events\StoreEventRequest;
use App\Http\Requests\Events\UpdateEventRequest;
use App\Models\Event;
use App\Models\Tenant;
use App\Services\EventService;
use App\Services\QrCodeService;
use App\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EventController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly EventService $events,
        private readonly QrCodeService $qrCodes,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tenant = $this->tenantContext->get();
        $isPlatformView = $tenant === null && ($user?->isSuperAdmin() ?? false);

        abort_if($tenant === null && ! $isPlatformView, 403);

        if ($tenant !== null) {
            Gate::authorize('viewAny', [Event::class, $tenant]);
        }

        $filterTenantId = $request->filled('tenant_id') ? (int) $request->query('tenant_id') : null;

        $eventsQuery = $isPlatformView
            ? Event::query()->when($filterTenantId !== null, fn ($q) => $q->where('tenant_id', $filterTenantId))
            : $tenant->events();

        $events = $eventsQuery
            ->with(['tenant:id,name,city', 'setting', 'primaryQrCode'])
            ->withCount(['photos as photos_count' => fn ($q) => $q->where('status', '!=', 'deleted')])
            ->latest('id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Event $event) => [
                'id' => $event->getKey(),
                'title' => $event->title,
                'slug' => $event->slug,
                'subtitle' => $event->subtitle,
                'venue_name' => $event->venue_name,
                'city' => $event->city ?? $event->tenant?->city,
                'tenant_name' => $event->tenant?->name,
                'event_date' => $event->event_date?->toDateString(),
                'timezone' => $event->timezone,
                'status' => $event->status->value,
                'status_label' => $event->status->label(),
                'public_url' => route('events.public.show', $event->slug),
                'qr_scan_count' => $event->primaryQrCode?->scan_count ?? 0,
                'photos_count' => $event->photos_count ?? 0,
                'photo_limit_per_session' => $event->setting?->photo_limit_per_session ?? 10,
                'gallery_visibility' => $event->setting?->gallery_visibility->value ?? GalleryVisibility::Public->value,
            ]);

        return Inertia::render('Events/Index', [
            'events' => $events,
            'canCreate' => $tenant !== null && Gate::allows('create', [Event::class, $tenant]),
            'isPlatformView' => $isPlatformView,
            'workspaces' => $isPlatformView
                ? Tenant::query()->orderBy('name')->get(['id', 'name'])
                : [],
            'filterTenantId' => $filterTenantId,
        ]);
    }

    public function create(): Response
    {
        $tenant = $this->tenantContext->get();
        abort_if($tenant === null, 403);

        Gate::authorize('create', [Event::class, $tenant]);

        $defaultLimit = $tenant->activeSubscription?->default_photo_limit_per_session ?? 10;
        $eventCredits = (int) $tenant->event_credits;

        return Inertia::render('Events/Create', [
            'eventCredits' => $eventCredits,
            'defaults' => [
                'timezone' => $tenant->default_timezone ?? 'Asia/Jakarta',
                'city' => $tenant->city ?? '',
                'photo_limit_per_session' => $defaultLimit,
                'session_expiry_minutes' => 1440,
                'gallery_visibility' => GalleryVisibility::Public->value,
                'guest_download_enabled' => true,
                'live_gallery_enabled' => true,
                'show_guest_name' => true,
                'show_capture_time' => true,
                'moderation_mode' => ModerationMode::AutoPublish->value,
                'require_frame' => false,
                'require_consent' => true,
                'retention_days' => '',
                'status' => $eventCredits > 0 ? EventStatus::Active->value : EventStatus::Draft->value,
            ],
            'options' => $this->formOptions(),
        ]);
    }

    public function store(StoreEventRequest $request): RedirectResponse
    {
        $tenant = $this->tenantContext->get();
        abort_if($tenant === null, 403);

        $event = $this->events->create(
            tenant: $tenant,
            actor: $request->user(),
            data: $request->validated(),
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('events.show', $event)
            ->with('status', "Event \"{$event->title}\" created with QR code.");
    }

    public function show(Event $event): Response
    {
        Gate::authorize('view', $event);

        $event->load(['setting', 'primaryQrCode']);
        $qrCode = $event->primaryQrCode;
        $qrTargetUrl = $qrCode
            ? route('qr.redirect', $qrCode->code)
            : route('events.public.show', $event->slug);

        return Inertia::render('Events/Show', [
            'event' => [
                'id' => $event->getKey(),
                'title' => $event->title,
                'slug' => $event->slug,
                'subtitle' => $event->subtitle,
                'description' => $event->description,
                'venue_name' => $event->venue_name,
                'event_date' => $event->event_date?->toDateString(),
                'timezone' => $event->timezone,
                'status' => $event->status->value,
                'status_label' => $event->status->label(),
                'branding' => $event->branding ?? [],
                'public_url' => route('events.public.show', $event->slug),
                'qr_url' => $qrTargetUrl,
                'qr_svg' => $this->qrCodes->renderSvg($qrTargetUrl, 240),
                'qr_scan_count' => $qrCode?->scan_count ?? 0,
            ],
            'setting' => $event->setting ? [
                'photo_limit_per_session' => $event->setting->photo_limit_per_session,
                'session_expiry_minutes' => $event->setting->session_expiry_minutes,
                'gallery_visibility' => $event->setting->gallery_visibility->value,
                'gallery_visibility_label' => $event->setting->gallery_visibility->label(),
                'guest_download_enabled' => $event->setting->guest_download_enabled,
                'live_gallery_enabled' => $event->setting->live_gallery_enabled,
                'show_guest_name' => $event->setting->show_guest_name,
                'show_capture_time' => $event->setting->show_capture_time,
                'moderation_mode' => $event->setting->moderation_mode->value,
                'moderation_mode_label' => $event->setting->moderation_mode->label(),
                'require_frame' => $event->setting->require_frame,
                'require_consent' => $event->setting->require_consent,
                'has_access_pin' => $event->setting->hasAccessPin(),
            ] : null,
            'canUpdate' => Gate::allows('update', $event),
            'statuses' => collect(EventStatus::cases())->map(fn (EventStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ]),
        ]);
    }

    public function edit(Event $event): Response
    {
        Gate::authorize('update', $event);
        $event->load('setting');

        return Inertia::render('Events/Edit', [
            'event' => [
                'id' => $event->getKey(),
                'title' => $event->title,
                'slug' => $event->slug,
                'subtitle' => $event->subtitle ?? '',
                'description' => $event->description ?? '',
                'venue_name' => $event->venue_name ?? '',
                'city' => $event->city ?? '',
                'event_date' => $event->event_date?->toDateString() ?? '',
                'timezone' => $event->timezone,
                'status' => $event->status->value,
                'primary_color' => $event->branding['primary_color'] ?? '#b45309',
                'accent_color' => $event->branding['accent_color'] ?? '#fef3c7',
                'welcome_message' => $event->branding['welcome_message'] ?? '',
                'photo_limit_per_session' => $event->setting?->photo_limit_per_session ?? 10,
                'session_expiry_minutes' => $event->setting?->session_expiry_minutes ?? 1440,
                'gallery_visibility' => $event->setting?->gallery_visibility->value ?? GalleryVisibility::Public->value,
                'guest_download_enabled' => $event->setting?->guest_download_enabled ?? true,
                'live_gallery_enabled' => $event->setting?->live_gallery_enabled ?? true,
                'show_guest_name' => $event->setting?->show_guest_name ?? true,
                'show_capture_time' => $event->setting?->show_capture_time ?? true,
                'moderation_mode' => $event->setting?->moderation_mode->value ?? ModerationMode::AutoPublish->value,
                'require_frame' => $event->setting?->require_frame ?? false,
                'require_consent' => $event->setting?->require_consent ?? true,
                'consent_text' => $event->setting?->consent_text ?? '',
                'has_access_pin' => $event->setting?->hasAccessPin() ?? false,
                'retention_days' => $event->setting?->retention_days ?? '',
            ],
            'options' => $this->formOptions(),
        ]);
    }

    public function update(UpdateEventRequest $request, Event $event): RedirectResponse
    {
        $this->events->update(
            event: $event,
            actor: $request->user(),
            data: $request->validated(),
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('events.show', $event)
            ->with('status', 'Event settings saved.');
    }

    public function updateStatus(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);

        $validated = $request->validate([
            'status' => ['required', Rule::enum(EventStatus::class)],
        ]);

        try {
            $this->events->transitionStatus(
                event: $event,
                actor: $request->user(),
                status: EventStatus::from($validated['status']),
                ipAddress: $request->ip(),
            );
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?? 'Unable to change event status.';

            return back()->withErrors($exception->errors())->with('error', $message);
        }

        return back()->with('status', 'Event status updated.');
    }

    public function downloadQr(Event $event): HttpResponse
    {
        Gate::authorize('view', $event);

        $qrCode = $event->primaryQrCode()->first();
        $url = $qrCode
            ? route('qr.redirect', $qrCode->code)
            : route('events.public.show', $event->slug);

        $svg = $this->qrCodes->renderSvg($url, 512);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => "attachment; filename=\"wedmoments-{$event->slug}-qr.svg\"",
        ]);
    }

    public function qrCard(Event $event): Response
    {
        Gate::authorize('view', $event);
        $event->load('primaryQrCode');

        $qrCode = $event->primaryQrCode;
        $qrTargetUrl = $qrCode
            ? route('qr.redirect', $qrCode->code)
            : route('events.public.show', $event->slug);

        return Inertia::render('Events/QrCard', [
            'event' => [
                'id' => $event->getKey(),
                'title' => $event->title,
                'slug' => $event->slug,
                'subtitle' => $event->subtitle,
                'venue_name' => $event->venue_name,
                'city' => $event->city,
                'event_date' => $event->event_date?->format('d M Y'),
                'primary_color' => $event->branding['primary_color'] ?? '#b45309',
                'accent_color' => $event->branding['accent_color'] ?? '#fef3c7',
            ],
            'qrTargetUrl' => $qrTargetUrl,
            'qrSvg' => $this->qrCodes->renderSvg($qrTargetUrl, 420),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'timezones' => [
                'Asia/Jakarta',
                'Asia/Makassar',
                'Asia/Jayapura',
                'Asia/Singapore',
                'UTC',
            ],
            'statuses' => collect(EventStatus::cases())->map(fn (EventStatus $s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ]),
            'visibilities' => collect(GalleryVisibility::cases())->map(fn (GalleryVisibility $v) => [
                'value' => $v->value,
                'label' => $v->label(),
            ]),
            'moderationModes' => collect(ModerationMode::cases())->map(fn (ModerationMode $m) => [
                'value' => $m->value,
                'label' => $m->label(),
            ]),
        ];
    }
}
