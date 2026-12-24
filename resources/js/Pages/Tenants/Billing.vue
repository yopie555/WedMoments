<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    tenant: { type: Object, required: true },
    subscription: { type: Object, default: null },
    usage: { type: Object, required: true },
    creditTransactions: { type: Array, default: () => [] },
    plans: { type: Array, default: () => [] },
    canManageBilling: { type: Boolean, default: false },
});

function selectPlan(planCode) {
    router.post(`/tenants/${props.tenant.id}/billing/plan`, {
        plan_code: planCode,
    });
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
            <h2 class="text-base font-semibold text-stone-950">How Pay-Per-Event Works</h2>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-stone-600">
                <li>Creating a <strong>Draft</strong> event and designing Twibbon frames in Studio is free.</li>
                <li>Activating an event (<code>Draft → Active</code>) consumes <strong>1 Event Credit</strong> once per event (pausing or re-opening the same event is free).</li>
                <li>To purchase more Event Credits or upgrade your feature tier (ZIP export, Staff accounts, Custom domain), contact the WedMoments owner.</li>
            </ul>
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
