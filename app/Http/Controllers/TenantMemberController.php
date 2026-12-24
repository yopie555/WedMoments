<?php

namespace App\Http\Controllers;

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class TenantMemberController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
    ) {}

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        Gate::authorize('manageMembers', $tenant);
        $tenant->loadMissing('activeSubscription');

        $staffAllowed = (bool) ($tenant->activeSubscription?->features['staff_accounts'] ?? false);
        if (! $staffAllowed) {
            return back()->with('error', 'Staff accounts require a Business or Enterprise plan.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'in:moderate_photos,manage_gallery,view_analytics'],
        ]);

        $user = User::query()->firstOrCreate(
            ['email' => $validated['email']],
            [
                'name' => $validated['name'],
                'password' => Str::random(24),
                'is_super_admin' => false,
                'status' => 'active',
            ],
        );

        $tenant->members()->syncWithoutDetaching([
            $user->getKey() => [
                'role' => TenantRole::EventStaff->value,
                'permissions' => $validated['permissions'] ?? ['moderate_photos', 'manage_gallery'],
                'joined_at' => now(),
            ],
        ]);

        $this->auditLogs->record(
            action: 'tenant.staff_added',
            actor: $request->user(),
            tenant: $tenant,
            subject: $user,
            metadata: ['role' => TenantRole::EventStaff->value],
            ipAddress: $request->ip(),
        );

        return back()->with('status', "Added {$user->email} as Event Staff.");
    }

    public function destroy(Request $request, Tenant $tenant, TenantMember $member): RedirectResponse
    {
        Gate::authorize('manageMembers', $tenant);
        abort_if($member->tenant_id !== $tenant->getKey(), 404);

        if ($member->user_id === $tenant->owner_id) {
            return back()->with('error', 'Cannot remove the workspace owner.');
        }

        $member->delete();

        $this->auditLogs->record(
            action: 'tenant.staff_removed',
            actor: $request->user(),
            tenant: $tenant,
            metadata: ['removed_user_id' => $member->user_id],
            ipAddress: $request->ip(),
        );

        return back()->with('status', 'Staff member removed.');
    }
}
