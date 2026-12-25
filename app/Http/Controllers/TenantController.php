<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateTenantRequest;
use App\Models\Tenant;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
    ) {}

    public function show(Tenant $tenant): Response
    {
        Gate::authorize('view', $tenant);

        $tenant->load([
            'activeSubscription',
            'memberships.user:id,name,email,status',
        ]);

        return Inertia::render('Tenants/Settings', [
            'tenant' => [
                'id' => $tenant->getKey(),
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status,
                'default_timezone' => $tenant->default_timezone,
                'city' => $tenant->city ?? '',
            ],
            'subscription' => $tenant->activeSubscription ? [
                'plan_code' => $tenant->activeSubscription->plan_code->value,
                'status' => $tenant->activeSubscription->status->value,
                'max_events' => $tenant->activeSubscription->max_events,
                'max_storage_mb' => $tenant->activeSubscription->max_storage_mb,
                'default_photo_limit_per_session' => $tenant->activeSubscription->default_photo_limit_per_session,
            ] : null,
            'members' => $tenant->memberships->map(fn ($membership) => [
                'id' => $membership->getKey(),
                'user_id' => $membership->user_id,
                'name' => $membership->user?->name,
                'email' => $membership->user?->email,
                'role' => $membership->role->value,
                'role_label' => $membership->role->label(),
            ]),
            'canUpdate' => Gate::allows('update', $tenant),
            'timezones' => [
                'Asia/Jakarta',
                'Asia/Makassar',
                'Asia/Jayapura',
                'Asia/Singapore',
                'UTC',
            ],
        ]);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validated();

        $tenant->update([
            'name' => $validated['name'],
            'city' => filled($validated['city'] ?? null) ? trim((string) $validated['city']) : null,
            'default_timezone' => $validated['default_timezone'],
        ]);

        $this->auditLogs->record(
            action: 'tenant.updated',
            actor: $request->user(),
            tenant: $tenant,
            subject: $tenant,
            metadata: $validated,
            ipAddress: $request->ip(),
        );

        return back()->with('status', 'Workspace settings updated.');
    }
}
