<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\PlanCode;
use App\Models\Tenant;
use App\Services\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
    ) {}

    public function show(Tenant $tenant): Response
    {
        Gate::authorize('update', $tenant);
        $tenant->load('activeSubscription');

        $usedBytes = $this->subscriptions->usedStorageBytes($tenant);
        $activeEventsCount = $tenant->events()->where('status', '!=', EventStatus::Archived->value)->count();

        return Inertia::render('Tenants/Billing', [
            'tenant' => [
                'id' => $tenant->getKey(),
                'name' => $tenant->name,
            ],
            'subscription' => $tenant->activeSubscription ? [
                'plan_code' => $tenant->activeSubscription->plan_code->value,
                'status' => $tenant->activeSubscription->status->value,
                'max_events' => $tenant->activeSubscription->max_events,
                'max_storage_mb' => $tenant->activeSubscription->max_storage_mb,
                'default_photo_limit_per_session' => $tenant->activeSubscription->default_photo_limit_per_session,
                'features' => $tenant->activeSubscription->features ?? [],
            ] : null,
            'usage' => [
                'active_events' => $activeEventsCount,
                'storage_mb' => round($usedBytes / (1024 * 1024), 2),
            ],
            'plans' => $this->subscriptions->catalog(),
        ]);
    }

    public function changePlan(Request $request, Tenant $tenant): RedirectResponse
    {
        Gate::authorize('update', $tenant);

        $validated = $request->validate([
            'plan_code' => ['required', Rule::enum(PlanCode::class)],
        ]);

        $plan = PlanCode::from($validated['plan_code']);
        $this->subscriptions->changePlan($tenant, $plan, $request->user(), $request->ip());

        return back()->with('status', 'Workspace plan updated to '.ucfirst($plan->value).'.');
    }
}
