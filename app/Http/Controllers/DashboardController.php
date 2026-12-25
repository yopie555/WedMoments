<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\PhotoStatus;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventCreditTransaction;
use App\Models\Photo;
use App\Models\Tenant;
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
        $user = $request->user();
        $tenant = $this->tenantContext->get();

        if ($tenant === null && $user?->isSuperAdmin()) {
            $recentEvents = Event::query()
                ->with('tenant:id,name')
                ->latest('id')
                ->limit(8)
                ->get(['id', 'tenant_id', 'title', 'slug', 'status', 'event_date', 'timezone'])
                ->map(fn (Event $event) => [
                    'id' => $event->getKey(),
                    'title' => $event->title,
                    'slug' => $event->slug,
                    'tenant_name' => $event->tenant?->name,
                    'status' => $event->status->value,
                    'status_label' => $event->status->label(),
                    'event_date' => $event->event_date?->toDateString(),
                    'timezone' => $event->timezone,
                ]);

            $recentAuditLogs = AuditLog::query()
                ->with('tenant:id,name')
                ->latest('id')
                ->limit(8)
                ->get(['id', 'tenant_id', 'action', 'created_at'])
                ->map(fn (AuditLog $log) => [
                    'id' => $log->getKey(),
                    'action' => $log->action,
                    'tenant_name' => $log->tenant?->name,
                    'created_at' => $log->created_at?->toIso8601String(),
                ]);

            return Inertia::render('Dashboard', [
                'subscription' => null,
                'activeEventsCount' => Event::query()->where('status', EventStatus::Active->value)->count(),
                'eventCredits' => (int) Tenant::query()->sum('event_credits'),
                'recentEvents' => $recentEvents,
                'memberCount' => 0,
                'recentAuditLogs' => $recentAuditLogs,
                'platformSummary' => [
                    'total_tenants' => Tenant::query()->count(),
                    'active_tenants' => Tenant::query()->where('status', 'active')->count(),
                    'total_events' => Event::query()->count(),
                    'active_events' => Event::query()->where('status', EventStatus::Active->value)->count(),
                    'total_photos' => Photo::query()->where('status', '!=', PhotoStatus::Deleted->value)->count(),
                    'total_credits_remaining' => (int) Tenant::query()->sum('event_credits'),
                    'total_revenue_idr' => (int) EventCreditTransaction::query()->where('delta', '>', 0)->sum('amount_idr'),
                ],
            ]);
        }

        $tenant?->loadMissing(['activeSubscription', 'memberships.user:id,name,email']);

        $activeEventsCount = $tenant
            ? $tenant->events()->where('status', '!=', EventStatus::Archived->value)->count()
            : 0;

        $recentEvents = $tenant
            ? $tenant->events()->latest('id')->limit(5)->get(['id', 'title', 'slug', 'status', 'event_date', 'timezone'])
                ->map(fn (Event $event) => [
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
            'platformSummary' => null,
        ]);
    }
}
