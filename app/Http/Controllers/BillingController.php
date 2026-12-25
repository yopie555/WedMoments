<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\PlanCode;
use App\Models\CreditOrder;
use App\Models\EventCreditTransaction;
use App\Models\Tenant;
use App\Services\CreditOrderService;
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
        private readonly CreditOrderService $orders,
    ) {}

    public function show(Request $request, Tenant $tenant): Response
    {
        Gate::authorize('update', $tenant);
        $tenant->load('activeSubscription');

        $usedBytes = $this->subscriptions->usedStorageBytes($tenant);
        $activeEventsCount = $tenant->events()->where('status', '!=', EventStatus::Archived->value)->count();
        $activatedEventsCount = $tenant->events()->whereNotNull('credit_consumed_at')->count();

        $creditTransactions = $tenant->creditTransactions()
            ->with('event:id,title')
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (EventCreditTransaction $tx) => [
                'id' => $tx->getKey(),
                'delta' => $tx->delta,
                'balance_after' => $tx->balance_after,
                'type' => $tx->type,
                'amount_idr' => $tx->amount_idr,
                'note' => $tx->note,
                'event_title' => $tx->event?->title,
                'created_at' => $tx->created_at?->toIso8601String(),
            ]);

        $creditOrders = CreditOrder::query()
            ->where('tenant_id', $tenant->getKey())
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (CreditOrder $order) => [
                'id' => $order->getKey(),
                'order_code' => $order->order_code,
                'credits' => $order->credits,
                'amount_idr' => $order->amount_idr,
                'status' => $order->status,
                'payment_method' => $order->payment_method,
                'snap_redirect_url' => $order->snap_redirect_url,
                'note' => $order->note,
                'created_at' => $order->created_at?->toIso8601String(),
                'paid_at' => $order->paid_at?->toIso8601String(),
            ]);

        return Inertia::render('Tenants/Billing', [
            'tenant' => [
                'id' => $tenant->getKey(),
                'name' => $tenant->name,
                'event_credits' => (int) $tenant->event_credits,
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
                'activated_events' => $activatedEventsCount,
                'storage_mb' => round($usedBytes / (1024 * 1024), 2),
            ],
            'creditTransactions' => $creditTransactions,
            'creditOrders' => $creditOrders,
            'creditBundles' => $this->orders->bundles(),
            'gatewayConfigured' => $this->orders->gatewayConfigured(),
            'plans' => $this->subscriptions->catalog(),
            'canManageBilling' => (bool) $request->user()?->is_super_admin,
        ]);
    }

    public function createOrder(Request $request, Tenant $tenant): RedirectResponse
    {
        Gate::authorize('update', $tenant);

        $validated = $request->validate([
            'bundle_code' => ['required', 'string', 'max:32'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $order = $this->orders->createOrder(
            tenant: $tenant,
            user: $request->user(),
            bundleCode: $validated['bundle_code'],
            note: $validated['note'] ?? null,
            ipAddress: $request->ip(),
        );

        $message = $order->snap_redirect_url
            ? "Order {$order->order_code} created. Click 'Pay Online' to complete payment."
            : "Order {$order->order_code} created. Complete transfer and send code to the WedMoments owner for confirmation.";

        return back()->with('status', $message);
    }

    public function cancelOrder(Request $request, Tenant $tenant, CreditOrder $creditOrder): RedirectResponse
    {
        Gate::authorize('update', $tenant);
        abort_if($creditOrder->tenant_id !== $tenant->getKey(), 404);

        if ($creditOrder->status === 'pending') {
            $creditOrder->update(['status' => 'cancelled']);
        }

        return back()->with('status', "Order {$creditOrder->order_code} cancelled.");
    }

    public function changePlan(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless(
            $request->user()?->is_super_admin,
            403,
            'Plan upgrades and event credit top-ups are managed by the WedMoments platform owner.',
        );

        $validated = $request->validate([
            'plan_code' => ['required', Rule::enum(PlanCode::class)],
        ]);

        $plan = PlanCode::from($validated['plan_code']);
        $this->subscriptions->changePlan($tenant, $plan, $request->user(), $request->ip());

        return back()->with('status', 'Workspace plan updated to '.ucfirst($plan->value).'.');
    }
}
