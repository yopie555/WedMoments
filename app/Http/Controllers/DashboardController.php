<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function __invoke(Request $request): Response
    {
        $tenant = $this->tenantContext->get();
        $tenant?->loadMissing(['activeSubscription', 'memberships.user:id,name,email']);

        $activeEventsCount = $tenant
            ? $tenant->events()->where('status', '!=', EventStatus::Archived->value)->count()
            : 0;

        $recentEvents = $tenant
            ? $tenant->events()->latest('id')->limit(5)->get(['id', 'title', 'slug', 'status', 'event_date', 'timezone'])
                ->map(fn ($event) => [
                    'id' => $event->getKey(),
                    'title' => $event->title,
                    'slug' => $event->slug,
                    'status' => $event->status->value,
                    'status_label' => $event->status->label(),
                    'event_date' => $event->event_date?->toDateString(),
                    'timezone' => $event->timezone,
                ])
            : [];

        return Inertia::render('Dashboard', [
            'subscription' => $tenant?->activeSubscription ? [
                'plan_code' => $tenant->activeSubscription->plan_code->value,
                'status' => $tenant->activeSubscription->status->value,
                'max_events' => $tenant->activeSubscription->max_events,
                'max_storage_mb' => $tenant->activeSubscription->max_storage_mb,
                'default_photo_limit_per_session' => $tenant->activeSubscription->default_photo_limit_per_session,
            ] : null,
            'activeEventsCount' => $activeEventsCount,
            'eventCredits' => (int) ($tenant?->event_credits ?? 0),
            'recentEvents' => $recentEvents,
            'memberCount' => $tenant?->memberships->count() ?? 0,
            'recentAuditLogs' => $tenant
                ? $tenant->auditLogs()->latest('id')->limit(5)->get(['id', 'action', 'created_at'])
                : [],
        ]);
    }
}
