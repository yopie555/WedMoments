<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PlanCode;
use App\Http\Controllers\Controller;
use App\Models\PartnerInvitation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\SubscriptionService;
use App\Services\TenantProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class TenantDirectoryController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly TenantProvisioningService $provisioning,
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

        $invitations = PartnerInvitation::query()
            ->with(['usedByUser:id,name,email', 'createdTenant:id,name,slug'])
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (PartnerInvitation $invitation) => [
                'id' => $invitation->getKey(),
                'token' => $invitation->token,
                'invite_url' => url('/register?invite='.$invitation->token),
                'label' => $invitation->label,
                'workspace_name' => $invitation->workspace_name,
                'email' => $invitation->email,
                'plan_code' => $invitation->plan_code->value,
                'status' => $invitation->statusLabel(),
                'expires_at' => $invitation->expires_at?->toIso8601String(),
                'used_at' => $invitation->used_at?->toIso8601String(),
                'used_by' => $invitation->usedByUser ? [
                    'name' => $invitation->usedByUser->name,
                    'email' => $invitation->usedByUser->email,
                ] : null,
                'created_tenant' => $invitation->createdTenant ? [
                    'name' => $invitation->createdTenant->name,
                    'slug' => $invitation->createdTenant->slug,
                ] : null,
                'created_at' => $invitation->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Tenants', [
            'tenants' => $tenants,
            'plans' => $this->subscriptions->catalog(),
            'invitations' => $invitations,
        ]);
    }

    public function createInvitation(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:120'],
            'workspace_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255'],
            'plan_code' => ['required', Rule::enum(PlanCode::class)],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $plan = PlanCode::from($validated['plan_code']);
        $expiresAt = ! empty($validated['expires_in_days'])
            ? now()->addDays((int) $validated['expires_in_days'])
            : null;

        $invitation = PartnerInvitation::query()->create([
            'token' => Str::random(40),
            'label' => $validated['label'] ?: null,
            'workspace_name' => $validated['workspace_name'] ?: null,
            'email' => $validated['email'] ?: null,
            'plan_code' => $plan,
            'created_by' => $request->user()->getKey(),
            'expires_at' => $expiresAt,
        ]);

        $this->auditLogs->record(
            action: 'admin.partner_invitation_created',
            actor: $request->user(),
            subject: $invitation,
            metadata: [
                'plan_code' => $plan->value,
                'email' => $invitation->email,
                'workspace_name' => $invitation->workspace_name,
            ],
            ipAddress: $request->ip(),
        );

        return back()->with('status', 'Partner WO invitation link created. Copy and share it privately with your partner.');
    }

    public function revokeInvitation(Request $request, PartnerInvitation $invitation): RedirectResponse
    {
        if ($invitation->used_at !== null) {
            return back()->with('error', 'This partner invitation has already been used.');
        }

        if ($invitation->revoked_at === null) {
            $invitation->update(['revoked_at' => now()]);

            $this->auditLogs->record(
                action: 'admin.partner_invitation_revoked',
                actor: $request->user(),
                subject: $invitation,
                ipAddress: $request->ip(),
            );
        }

        return back()->with('status', 'Partner invitation revoked.');
    }

    public function provisionPartner(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'workspace_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::defaults()],
            'plan_code' => ['required', Rule::enum(PlanCode::class)],
            'timezone' => ['nullable', 'string', 'timezone'],
        ]);

        $plan = PlanCode::from($validated['plan_code']);

        [$user, $tenant] = DB::transaction(function () use ($validated, $plan, $request): array {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'email_verified_at' => now(),
                'is_super_admin' => false,
                'status' => 'active',
            ]);

            $tenant = $this->provisioning->createForOwner(
                owner: $user,
                name: $validated['workspace_name'],
                plan: $plan,
                timezone: $validated['timezone'] ?? 'Asia/Jakarta',
                ipAddress: $request->ip(),
            );

            $this->auditLogs->record(
                action: 'admin.partner_provisioned',
                actor: $request->user(),
                tenant: $tenant,
                subject: $user,
                metadata: ['plan_code' => $plan->value],
                ipAddress: $request->ip(),
            );

            return [$user, $tenant];
        });

        return back()->with('status', "Partner workspace \"{$tenant->name}\" created for {$user->email}.");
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
