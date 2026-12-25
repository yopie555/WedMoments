<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\PhotoStatus;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventCreditTransaction;
use App\Models\Photo;
use App\Models\Tenant;
use App\Models\User;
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
            $city = trim((string) $request->query('city', ''));
            $ownerId = $request->filled('owner_id') ? (int) $request->query('owner_id') : null;
            $hasFilter = $city !== '' || $ownerId !== null;
            $cityLower = mb_strtolower($city);

            $tenantsQuery = Tenant::query();
            if ($ownerId !== null) {
                $tenantsQuery->where('owner_id', $ownerId);
            }
            if ($city !== '') {
                $tenantsQuery->where(function ($query) use ($cityLower): void {
                    $query->whereRaw('LOWER(city) = ?', [$cityLower])
                        ->orWhereHas('events', fn ($eq) => $eq->whereRaw('LOWER(city) = ?', [$cityLower]));
                });
            }

            $scopedTenantIds = (clone $tenantsQuery)->pluck('id');

            $eventsQuery = Event::query()->whereIn('tenant_id', $scopedTenantIds);
            if ($city !== '') {
                $eventsQuery->where(function ($query) use ($cityLower): void {
                    $query->whereRaw('LOWER(events.city) = ?', [$cityLower])
                        ->orWhere(function ($fallback) use ($cityLower): void {
                            $fallback->whereNull('events.city')
                                ->whereHas('tenant', fn ($tq) => $tq->whereRaw('LOWER(city) = ?', [$cityLower]));
                        });
                });
            }

            $scopedEventIds = (clone $eventsQuery)->pluck('id');

            $recentEvents = (clone $eventsQuery)
                ->with('tenant:id,name,city')
                ->latest('id')
                ->limit(8)
                ->get(['id', 'tenant_id', 'title', 'slug', 'city', 'status', 'event_date', 'timezone'])
                ->map(fn (Event $event) => [
                    'id' => $event->getKey(),
                    'title' => $event->title,
                    'slug' => $event->slug,
                    'city' => $event->city ?? $event->tenant?->city,
                    'tenant_name' => $event->tenant?->name,
                    'status' => $event->status->value,
                    'status_label' => $event->status->label(),
                    'event_date' => $event->event_date?->toDateString(),
                    'timezone' => $event->timezone,
                ]);

            $recentAuditLogs = AuditLog::query()
                ->with('tenant:id,name')
                ->when($hasFilter, fn ($q) => $q->whereIn('tenant_id', $scopedTenantIds))
                ->latest('id')
                ->limit(8)
                ->get(['id', 'tenant_id', 'action', 'created_at'])
                ->map(fn (AuditLog $log) => [
                    'id' => $log->getKey(),
                    'action' => $log->action,
                    'tenant_name' => $log->tenant?->name,
                    'created_at' => $log->created_at?->toIso8601String(),
                ]);

            $cities = Tenant::query()
                ->whereNotNull('city')
                ->pluck('city')
                ->merge(Event::query()->whereNotNull('city')->pluck('city'))
                ->map(fn ($value) => trim((string) $value))
                ->filter()
                ->unique(fn ($value) => mb_strtolower($value))
                ->sort()
                ->values()
                ->all();

            $owners = User::query()
                ->whereHas('ownedTenants')
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $owner) => [
                    'id' => $owner->getKey(),
                    'name' => $owner->name,
                    'email' => $owner->email,
                ])
                ->all();

            return Inertia::render('Dashboard', [
                'subscription' => null,
                'activeEventsCount' => (clone $eventsQuery)->where('status', EventStatus::Active->value)->count(),
                'eventCredits' => (int) (clone $tenantsQuery)->sum('event_credits'),
                'recentEvents' => $recentEvents,
                'memberCount' => 0,
                'recentAuditLogs' => $recentAuditLogs,
                'platformSummary' => [
                    'total_tenants' => (clone $tenantsQuery)->count(),
                    'active_tenants' => (clone $tenantsQuery)->where('status', 'active')->count(),
                    'total_events' => $scopedEventIds->count(),
                    'active_events' => (clone $eventsQuery)->where('status', EventStatus::Active->value)->count(),
                    'total_photos' => Photo::query()
                        ->whereIn('event_id', $scopedEventIds)
                        ->where('status', '!=', PhotoStatus::Deleted->value)
                        ->count(),
                    'total_credits_remaining' => (int) (clone $tenantsQuery)->sum('event_credits'),
                    'total_revenue_idr' => (int) EventCreditTransaction::query()
                        ->whereIn('tenant_id', $scopedTenantIds)
                        ->where('delta', '>', 0)
                        ->sum('amount_idr'),
                ],
                'platformFilters' => [
                    'city' => $city,
                    'owner_id' => $ownerId,
                    'cities' => $cities,
                    'owners' => $owners,
                ],
            ]);
        }

        $tenant?->loadMissing(['activeSubscription', 'memberships.user:id,name,email']);

        $activeEventsCount = $tenant
            ? $tenant->events()->where('status', '!=', EventStatus::Archived->value)->count()
            : 0;

        $recentEvents = $tenant
            ? $tenant->events()->latest('id')->limit(5)->get(['id', 'title', 'slug', 'city', 'status', 'event_date', 'timezone'])
                ->map(fn (Event $event) => [
                    'id' => $event->getKey(),
                    'title' => $event->title,
                    'slug' => $event->slug,
                    'city' => $event->city,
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
            'platformFilters' => null,
        ]);
    }
}
