<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PlanCode;
use App\Http\Controllers\Controller;
use App\Models\CreditOrder;
use App\Models\EventCreditTransaction;
use App\Models\PartnerInvitation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CreditOrderService;
use App\Services\EventCreditService;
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
        private readonly EventCreditService $credits,
        private readonly CreditOrderService $orders,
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
                'city' => $tenant->city,
                'event_credits' => (int) $tenant->event_credits,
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
                'initial_event_credits' => (int) $invitation->initial_event_credits,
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

        $creditTransactions = EventCreditTransaction::query()
            ->with(['tenant:id,name', 'event:id,title'])
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (EventCreditTransaction $tx) => [
                'id' => $tx->getKey(),
                'tenant_name' => $tx->tenant?->name ?? '—',
                'event_title' => $tx->event?->title,
                'delta' => $tx->delta,
                'balance_after' => $tx->balance_after,
                'type' => $tx->type,
                'amount_idr' => $tx->amount_idr,
                'note' => $tx->note,
                'created_at' => $tx->created_at?->toIso8601String(),
            ]);

        $creditOrders = CreditOrder::query()
            ->with(['tenant:id,name', 'user:id,name,email'])
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (CreditOrder $order) => [
                'id' => $order->getKey(),
                'order_code' => $order->order_code,
                'tenant_name' => $order->tenant?->name ?? '—',
                'user_email' => $order->user?->email,
                'credits' => $order->credits,
                'amount_idr' => $order->amount_idr,
                'status' => $order->status,
                'payment_method' => $order->payment_method,
                'note' => $order->note,
                'created_at' => $order->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Tenants', [
            'tenants' => $tenants,
            'plans' => $this->subscriptions->catalog(),
            'invitations' => $invitations,
            'creditTransactions' => $creditTransactions,
            'creditOrders' => $creditOrders,
        ]);
    }

    public function confirmOrder(Request $request, CreditOrder $creditOrder): RedirectResponse
    {
        $order = $this->orders->fulfill($creditOrder, $request->user(), ipAddress: $request->ip());

        return back()->with('status', "Order {$order->order_code} confirmed paid (+{$order->credits} credits).");
    }

    public function createInvitation(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:120'],
            'workspace_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255'],
            'plan_code' => ['required', Rule::enum(PlanCode::class)],
            'initial_event_credits' => ['nullable', 'integer', 'min:0', 'max:1000'],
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
            'initial_event_credits' => (int) ($validated['initial_event_credits'] ?? 0),
            'created_by' => $request->user()->getKey(),
            'expires_at' => $expiresAt,
        ]);

        $this->auditLogs->record(
            action: 'admin.partner_invitation_created',
            actor: $request->user(),
            subject: $invitation,
            metadata: [
                'plan_code' => $plan->value,
                'initial_event_credits' => $invitation->initial_event_credits,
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
            'initial_event_credits' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'city' => ['nullable', 'string', 'max:120'],
            'timezone' => ['nullable', 'string', 'timezone'],
        ]);

        $plan = PlanCode::from($validated['plan_code']);
        $initialCredits = (int) ($validated['initial_event_credits'] ?? 0);

        [$user, $tenant] = DB::transaction(function () use ($validated, $plan, $initialCredits, $request): array {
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
                initialCredits: $initialCredits,
                city: $validated['city'] ?? null,
            );

            $this->auditLogs->record(
                action: 'admin.partner_provisioned',
                actor: $request->user(),
                tenant: $tenant,
                subject: $user,
                metadata: ['plan_code' => $plan->value, 'initial_credits' => $initialCredits],
                ipAddress: $request->ip(),
            );

            return [$user, $tenant];
        });

        return back()->with('status', "Partner workspace \"{$tenant->name}\" created for {$user->email} with {$initialCredits} event credit(s).");
    }

    public function topUpCredits(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'delta' => ['required', 'integer', 'min:-1000', 'max:1000', 'not_in:0'],
            'amount_idr' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $delta = (int) $validated['delta'];

        $tx = $this->credits->adjust(
            tenant: $tenant,
            delta: $delta,
            type: $delta > 0 ? 'topup' : 'adjustment',
            actor: $request->user(),
            amountIdr: isset($validated['amount_idr']) ? (int) $validated['amount_idr'] : null,
            note: $validated['note'] ?: ($delta > 0 ? 'Owner manual top-up' : 'Owner credit adjustment'),
            ipAddress: $request->ip(),
        );

        $actionLabel = $delta > 0 ? "+{$delta}" : (string) $delta;

        return back()->with('status', "Updated \"{$tenant->name}\" credits ({$actionLabel}). New balance: {$tx->balance_after} event(s).");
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
