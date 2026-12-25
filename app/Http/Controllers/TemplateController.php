<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Template;
use App\Services\StorageService;
use App\Services\TemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TemplateController extends Controller
{
    public function __construct(
        private readonly TemplateService $templates,
        private readonly StorageService $storage,
    ) {}

    public function index(Event $event): Response
    {
        Gate::authorize('view', $event);
        $event->load(['setting', 'tenant']);

        $templates = $event->templates()
            ->with('overlayObject')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Template $template) => [
                'id' => $template->getKey(),
                'name' => $template->name,
                'description' => $template->description,
                'config' => $template->config ?? [],
                'is_published' => $template->is_published,
                'is_default' => $template->is_default,
                'overlay_url' => route('events.templates.overlay', [$event, $template]).'?v='.($template->updated_at?->timestamp ?? 1),
            ]);

        $tenant = $event->tenant;
        $wmConfig = $tenant?->watermarkConfig() ?? [
            'enabled' => false,
            'position' => 'bottom-right',
            'opacity' => 75,
            'scale' => 18,
            'tagline' => '',
        ];

        return Inertia::render('Templates/Index', [
            'event' => [
                'id' => $event->getKey(),
                'title' => $event->title,
                'slug' => $event->slug,
                'subtitle' => $event->subtitle,
                'venue_name' => $event->venue_name,
                'event_date' => $event->event_date?->format('d M Y'),
                'branding' => $event->branding ?? [],
                'require_frame' => (bool) ($event->setting?->require_frame ?? false),
            ],
            'tenantWatermark' => [
                'tenant_id' => $tenant?->getKey(),
                'has_image' => filled($tenant?->watermark_path),
                'image_url' => filled($tenant?->watermark_path)
                    ? route('events.public.watermark', $event->slug).'?v='.($tenant->updated_at?->timestamp ?? 1)
                    : null,
                ...$wmConfig,
            ],
            'templates' => $templates,
            'canUpdate' => Gate::allows('update', $event),
        ]);
    }

    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);

        $validated = $this->validateTemplatePayload($request);

        $this->templates->create(
            event: $event,
            actor: $request->user(),
            data: $validated,
            overlayFile: $request->file('overlay'),
            ipAddress: $request->ip(),
        );

        return back()->with('status', 'Twibbon template created.');
    }

    public function update(Request $request, Event $event, Template $template): RedirectResponse
    {
        Gate::authorize('update', $event);
        abort_if($template->event_id !== $event->getKey(), 404);

        $validated = $this->validateTemplatePayload($request, isUpdate: true);

        $this->templates->update(
            template: $template,
            actor: $request->user(),
            data: $validated,
            overlayFile: $request->file('overlay'),
            ipAddress: $request->ip(),
        );

        return back()->with('status', "Template \"{$template->name}\" updated.");
    }

    public function updateFramePolicy(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);

        $validated = $request->validate([
            'require_frame' => ['required', 'boolean'],
        ]);

        $event->setting()->updateOrCreate(
            ['event_id' => $event->getKey()],
            ['require_frame' => (bool) $validated['require_frame']],
        );

        return back()->with(
            'status',
            $validated['require_frame']
                ? 'Guests are now required to apply a frame before uploading.'
                : 'Photo frame is now optional for guests.',
        );
    }

    public function publish(Request $request, Event $event, Template $template): RedirectResponse
    {
        Gate::authorize('update', $event);
        abort_if($template->event_id !== $event->getKey(), 404);

        $validated = $request->validate([
            'is_published' => ['required', 'boolean'],
        ]);

        $this->templates->setPublished(
            template: $template,
            actor: $request->user(),
            published: (bool) $validated['is_published'],
            ipAddress: $request->ip(),
        );

        return back()->with('status', $validated['is_published'] ? 'Template published.' : 'Template unpublished.');
    }

    public function setDefault(Request $request, Event $event, Template $template): RedirectResponse
    {
        Gate::authorize('update', $event);
        abort_if($template->event_id !== $event->getKey(), 404);

        $this->templates->setDefault($template, $request->user(), $request->ip());

        return back()->with('status', "\"{$template->name}\" set as default frame.");
    }

    public function destroy(Event $event, Template $template): RedirectResponse
    {
        Gate::authorize('update', $event);
        abort_if($template->event_id !== $event->getKey(), 404);

        $template->delete();

        return back()->with('status', 'Template removed.');
    }

    public function overlayImage(Event $event, Template $template): HttpResponse
    {
        Gate::authorize('view', $event);
        abort_if($template->event_id !== $event->getKey() || $template->overlayObject === null, 404);

        if (! $this->storage->exists($template->overlayObject->disk, $template->overlayObject->object_key)) {
            abort(404);
        }

        $bytes = $this->storage->getBytes($template->overlayObject);

        return response($bytes, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function publicOverlayImage(string $slug, Template $template): HttpResponse
    {
        $event = Event::query()->where('slug', $slug)->firstOrFail();

        abort_if(
            $template->event_id !== $event->getKey()
            || ! $template->is_published
            || $template->overlayObject === null
            || ! $this->storage->exists($template->overlayObject->disk, $template->overlayObject->object_key),
            404,
        );

        $bytes = $this->storage->getBytes($template->overlayObject);

        return response($bytes, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTemplatePayload(Request $request, bool $isUpdate = false): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'mode' => ['nullable', 'in:studio,upload'],
            'aspect_ratio' => ['nullable', 'in:1:1,4:5,9:16,4:3'],
            'layout_style' => ['nullable', 'in:classic_border,polaroid,ribbon_bottom,double_banner,minimal_corners,circle_cutout,arch_cutout,gradient_glow,floral_wreath,magazine_cover'],
            'badge_label' => ['nullable', 'string', 'max:60'],
            'headline' => ['nullable', 'string', 'max:80'],
            'date_label' => ['nullable', 'string', 'max:60'],
            'sub_label' => ['nullable', 'string', 'max:80'],
            'primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'use_gradient' => ['nullable', 'boolean'],
            'accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'text_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'typography' => ['nullable', 'in:serif,sans,mono,script'],
            'text_align' => ['nullable', 'in:left,center,right'],
            'text_position' => ['nullable', 'in:bottom,top,split'],
            'headline_size' => ['nullable', 'integer', 'min:24', 'max:96'],
            'sub_size' => ['nullable', 'integer', 'min:14', 'max:48'],
            'text_offset_y' => ['nullable', 'integer', 'min:-120', 'max:120'],
            'letter_spacing' => ['nullable', 'in:normal,wide,extra_wide'],
            'text_shadow' => ['nullable', 'boolean'],
            'banner_style' => ['nullable', 'in:solid,gradient,pill,none'],
            'border_width' => ['nullable', 'integer', 'min:0', 'max:80'],
            'corner_radius' => ['nullable', 'integer', 'min:0', 'max:64'],
            'banner_opacity' => ['nullable', 'integer', 'min:20', 'max:100'],
            'show_ornaments' => ['nullable', 'boolean'],
            'logo_position' => ['nullable', 'in:top_center,top_left,top_right,above_text'],
            'logo_size' => ['nullable', 'integer', 'min:40', 'max:220'],
            'watermark_slot' => ['nullable', 'in:none,bottom-right,bottom-left,top-right,top-left,bottom-center'],
            'watermark_label' => ['nullable', 'string', 'max:80'],
            'regenerate_overlay' => [$isUpdate ? 'nullable' : 'sometimes', 'boolean'],
            'is_published' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'overlay' => ['nullable', 'file', 'mimes:png', 'max:5120'],
        ]);
    }
}
