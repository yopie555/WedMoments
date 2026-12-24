<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PlanCode;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\AuditLogService;
use App\Services\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TenantDirectoryController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly AuditLogService $auditLogs,
    ) {}

    public function __invoke(): Response
    {
        $tenants = Tenant::query()
            ->with(['owner:id,name,email', 'activeSubscription'])
            ->withCount(['memberships', 'events'])
            ->latest('id')
            ->paginate(15)
            ->through(fn (Tenant $tenant) => [
                'id' => $tenant->getKey(),
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status,
                'default_timezone' => $tenant->default_timezone,
                'owner' => $tenant->owner ? [
                    'name' => $tenant->owner->name,
                    'email' => $tenant->owner->email,
                ] : null,
                'plan_code' => $tenant->activeSubscription?->plan_code->value ?? 'none',
                'members_count' => $tenant->memberships_count,
                'events_count' => $tenant->events_count,
                'created_at' => $tenant->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Tenants', [
            'tenants' => $tenants,
            'plans' => $this->subscriptions->catalog(),
        ]);
    }

    public function updateStatus(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:active,suspended,archived'],
        ]);

        $tenant->update(['status' => $validated['status']]);

        $this->auditLogs->record(
            action: 'admin.tenant_status_changed',
            actor: $request->user(),
            tenant: $tenant,
            subject: $tenant,
            metadata: ['status' => $validated['status']],
            ipAddress: $request->ip(),
        );

        return back()->with('status', "Tenant \"{$tenant->name}\" marked as {$validated['status']}.");
    }

    public function updatePlan(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'plan_code' => ['required', Rule::enum(PlanCode::class)],
        ]);

        $plan = PlanCode::from($validated['plan_code']);
        $this->subscriptions->changePlan($tenant, $plan, $request->user(), $request->ip());

        return back()->with('status', "Tenant \"{$tenant->name}\" moved to ".ucfirst($plan->value).' plan.');
    }
}
