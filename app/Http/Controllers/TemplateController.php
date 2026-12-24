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
                'overlay_url' => route('events.templates.overlay', [$event, $template]),
            ]);

        return Inertia::render('Templates/Index', [
            'event' => [
                'id' => $event->getKey(),
                'title' => $event->title,
                'slug' => $event->slug,
                'subtitle' => $event->subtitle,
                'event_date' => $event->event_date?->format('d M Y'),
                'branding' => $event->branding ?? [],
                'require_frame' => (bool) ($event->setting?->require_frame ?? false),
            ],
            'templates' => $templates,
            'canUpdate' => Gate::allows('update', $event),
        ]);
    }

    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'headline' => ['nullable', 'string', 'max:80'],
            'date_label' => ['nullable', 'string', 'max:60'],
            'primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'typography' => ['nullable', 'in:serif,sans,mono'],
            'is_published' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'overlay' => ['nullable', 'file', 'mimes:png', 'max:5120'],
        ]);

        $this->templates->create(
            event: $event,
            actor: $request->user(),
            data: $validated,
            overlayFile: $request->file('overlay'),
            ipAddress: $request->ip(),
        );

        return back()->with('status', 'Twibbon template created.');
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
            || $template->overlayObject === null,
            404,
        );

        $bytes = $this->storage->getBytes($template->overlayObject);

        return response($bytes, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
