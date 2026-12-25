<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    tenant: { type: Object, required: true },
    subscription: { type: Object, default: null },
    usage: { type: Object, required: true },
    creditTransactions: { type: Array, default: () => [] },
    creditOrders: { type: Array, default: () => [] },
    creditBundles: { type: Array, default: () => [] },
    gatewayConfigured: { type: Boolean, default: false },
    plans: { type: Array, default: () => [] },
    canManageBilling: { type: Boolean, default: false },
});

function selectPlan(planCode) {
    router.post(`/tenants/${props.tenant.id}/billing/plan`, {
        plan_code: planCode,
    });
}

function orderBundle(bundleCode) {
    router.post(`/tenants/${props.tenant.id}/billing/orders`, {
        bundle_code: bundleCode,
    }, { preserveScroll: true });
}

function cancelOrder(order) {
    router.post(`/tenants/${props.tenant.id}/billing/orders/${order.id}/cancel`, {}, { preserveScroll: true });
}

function formatIdr(amount) {
    if (amount === null || amount === undefined) return '—';
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount);
}
</script>

<template>
    <Head :title="`Credits & Plan — ${tenant.name}`" />
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">Event Credits &amp; Usage</h1>
                <p class="mt-1 text-sm text-stone-600">{{ tenant.name }}</p>
            </div>
            <Link :href="`/tenants/${tenant.id}/settings`" class="text-sm font-medium text-stone-700 hover:underline">
                Back to workspace settings
            </Link>
        </div>

        <section class="mt-6 grid gap-4 sm:grid-cols-3">
            <article class="rounded-2xl border border-amber-200 bg-amber-50/70 p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-amber-900">Event Credits Remaining</p>
                <p class="mt-2 text-3xl font-bold text-stone-950">{{ tenant.event_credits }}</p>
                <p class="mt-1 text-xs text-stone-600">
                    1 credit is deducted when an event goes Active. {{ usage.activated_events }} event(s) activated to date.
                </p>
            </article>
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Current Tier</p>
                <p class="mt-2 text-2xl font-bold capitalize text-stone-950">{{ subscription?.plan_code ?? 'None' }}</p>
                <p class="mt-1 text-xs text-stone-500 capitalize">Status: {{ subscription?.status ?? 'inactive' }}</p>
            </article>
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Storage Used</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">
                    {{ usage.storage_mb }} / {{ subscription?.max_storage_mb ?? 0 }} MB
                </p>
                <p class="mt-1 text-xs text-stone-500">{{ usage.active_events }} non-archived event(s)</p>
            </article>
        </section>

        <section class="mt-6 rounded-2xl border border-stone-200 bg-white p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-stone-950">Buy Event Credits</h2>
                    <p class="mt-0.5 text-xs text-stone-500">
                        {{ gatewayConfigured
                            ? 'Pay directly via Midtrans (QRIS / Virtual Account) for instant credit activation.'
                            : 'Create a credit order invoice and share the order code with the WedMoments owner to activate.' }}
                    </p>
                </div>
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <article
                    v-for="bundle in creditBundles"
                    :key="bundle.code"
                    class="flex flex-col justify-between rounded-2xl border border-stone-200 bg-stone-50/70 p-4"
                >
                    <div>
                        <span class="inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-semibold text-amber-900">
                            {{ bundle.badge }}
                        </span>
                        <h3 class="mt-2 text-base font-bold text-stone-950">{{ bundle.name }}</h3>
                        <p class="mt-1 text-2xl font-bold text-amber-800">{{ formatIdr(bundle.amount_idr) }}</p>
                        <p class="mt-1 text-xs text-stone-600">+{{ bundle.credits }} Event Credit(s)</p>
                    </div>

                    <button
                        type="button"
                        @click="orderBundle(bundle.code)"
                        class="mt-4 min-h-10 w-full rounded-xl bg-amber-700 px-4 py-2 text-xs font-semibold text-white hover:bg-amber-800"
                    >
                        Order {{ bundle.credits }} Credit(s)
                    </button>
                </article>
            </div>

            <div v-if="creditOrders.length > 0" class="mt-6 overflow-x-auto border-t border-stone-100 pt-4">
                <h3 class="text-sm font-semibold text-stone-900">Your Credit Orders</h3>
                <table class="mt-3 w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-stone-200 text-xs uppercase tracking-wider text-stone-500">
                            <th scope="col" class="py-2 pr-4">Order Code</th>
                            <th scope="col" class="py-2 pr-4">Package</th>
                            <th scope="col" class="py-2 pr-4">Amount</th>
                            <th scope="col" class="py-2 pr-4">Status</th>
                            <th scope="col" class="py-2">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="order in creditOrders" :key="order.id">
                            <td class="py-2.5 pr-4 font-mono text-xs font-semibold text-stone-900">{{ order.order_code }}</td>
                            <td class="py-2.5 pr-4 text-xs text-stone-700">{{ order.credits }} credit(s) — {{ order.note }}</td>
                            <td class="py-2.5 pr-4 text-xs font-medium text-stone-900">{{ formatIdr(order.amount_idr) }}</td>
                            <td class="py-2.5 pr-4">
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold capitalize"
                                    :class="{
                                        'bg-emerald-100 text-emerald-800': order.status === 'paid',
                                        'bg-amber-100 text-amber-900': order.status === 'pending',
                                        'bg-stone-100 text-stone-600': order.status === 'cancelled' || order.status === 'expired',
                                    }"
                                >
                                    {{ order.status }}
                                </span>
                            </td>
                            <td class="py-2.5">
                                <div v-if="order.status === 'pending'" class="flex flex-wrap items-center gap-2">
                                    <a
                                        v-if="order.snap_redirect_url"
                                        :href="order.snap_redirect_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="rounded-lg bg-amber-700 px-2.5 py-1 text-xs font-semibold text-white hover:bg-amber-800"
                                    >
                                        Pay Online
                                    </a>
                                    <span v-else class="text-[11px] text-stone-500">Awaiting owner verification</span>
                                    <button
                                        type="button"
                                        @click="cancelOrder(order)"
                                        class="rounded-lg border border-stone-300 px-2 py-1 text-xs font-medium text-stone-600 hover:bg-stone-100"
                                    >
                                        Cancel
                                    </button>
                                </div>
                                <span v-else class="text-xs text-stone-400">—</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="mt-6 rounded-2xl border border-stone-200 bg-white p-6">
            <h2 class="text-base font-semibold text-stone-950">Credit Ledger</h2>
            <div v-if="creditTransactions.length === 0" class="mt-3 text-sm text-stone-500">
                No credit transactions yet.
            </div>
            <div v-else class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-stone-200 text-xs uppercase tracking-wider text-stone-500">
                            <th scope="col" class="py-2 pr-4">Type</th>
                            <th scope="col" class="py-2 pr-4">Credits</th>
                            <th scope="col" class="py-2 pr-4">Balance</th>
                            <th scope="col" class="py-2 pr-4">Amount (IDR)</th>
                            <th scope="col" class="py-2">Note / Event</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="tx in creditTransactions" :key="tx.id">
                            <td class="py-2.5 pr-4 text-xs font-medium capitalize text-stone-700">{{ tx.type.replace('_', ' ') }}</td>
                            <td class="py-2.5 pr-4 font-semibold" :class="tx.delta > 0 ? 'text-emerald-700' : 'text-rose-700'">
                                {{ tx.delta > 0 ? `+${tx.delta}` : tx.delta }}
                            </td>
                            <td class="py-2.5 pr-4 text-stone-800">{{ tx.balance_after }}</td>
                            <td class="py-2.5 pr-4 text-stone-600">{{ formatIdr(tx.amount_idr) }}</td>
                            <td class="py-2.5 text-stone-600">{{ tx.note || tx.event_title || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <article
                v-for="plan in plans"
                :key="plan.code"
                class="flex flex-col justify-between rounded-2xl border bg-white p-5"
                :class="subscription?.plan_code === plan.code ? 'border-amber-700 ring-1 ring-amber-700' : 'border-stone-200'"
            >
                <div>
                    <h2 class="text-lg font-bold text-stone-950">{{ plan.name }}</h2>
                    <ul class="mt-3 space-y-1.5 text-xs text-stone-600">
                        <li>{{ plan.max_storage_mb }} MB object storage</li>
                        <li>Default {{ plan.default_photo_limit_per_session }} photos / guest</li>
                        <li>ZIP export: {{ plan.features.zip_export ? 'Yes' : 'No' }}</li>
                        <li>Staff accounts: {{ plan.features.staff_accounts ? 'Yes' : 'No' }}</li>
                        <li>Custom domain: {{ plan.features.custom_domain ? 'Yes' : 'No' }}</li>
                    </ul>
                </div>

                <div class="mt-5">
                    <button
                        v-if="canManageBilling"
                        type="button"
                        :disabled="subscription?.plan_code === plan.code"
                        @click="selectPlan(plan.code)"
                        class="min-h-10 w-full rounded-xl px-4 py-2 text-xs font-semibold transition"
                        :class="subscription?.plan_code === plan.code
                            ? 'bg-stone-100 text-stone-500 cursor-default'
                            : 'bg-amber-700 text-white hover:bg-amber-800'"
                    >
                        {{ subscription?.plan_code === plan.code ? 'Current Tier' : `Set ${plan.name}` }}
                    </button>
                    <span
                        v-else-if="subscription?.plan_code === plan.code"
                        class="inline-flex min-h-9 w-full items-center justify-center rounded-xl bg-amber-100 px-3 py-1.5 text-xs font-semibold text-amber-900"
                    >
                        Active Tier
                    </span>
                    <span
                        v-else
                        class="inline-flex min-h-9 w-full items-center justify-center rounded-xl bg-stone-100 px-3 py-1.5 text-xs font-medium text-stone-500"
                    >
                        Owner Managed
                    </span>
                </div>
            </article>
        </section>
    </AppLayout>
</template>
