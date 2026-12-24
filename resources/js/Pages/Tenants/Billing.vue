<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    tenant: { type: Object, required: true },
    subscription: { type: Object, default: null },
    usage: { type: Object, required: true },
    plans: { type: Array, default: () => [] },
});

function selectPlan(planCode) {
    router.post(`/tenants/${props.tenant.id}/billing/plan`, {
        plan_code: planCode,
    });
}
</script>

<template>
    <Head :title="`Plans & Billing — ${tenant.name}`" />
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">Plans & Usage</h1>
                <p class="mt-1 text-sm text-stone-600">{{ tenant.name }}</p>
            </div>
            <Link :href="`/tenants/${tenant.id}/settings`" class="text-sm font-medium text-stone-700 hover:underline">
                Back to workspace settings
            </Link>
        </div>

        <section class="mt-6 grid gap-4 sm:grid-cols-3">
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Current Plan</p>
                <p class="mt-2 text-2xl font-bold capitalize text-stone-950">{{ subscription?.plan_code ?? 'None' }}</p>
                <p class="mt-1 text-xs text-stone-500 capitalize">Status: {{ subscription?.status ?? 'inactive' }}</p>
            </article>
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Events Used</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">
                    {{ usage.active_events }} / {{ subscription?.max_events ?? 0 }}
                </p>
            </article>
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Storage Used</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">
                    {{ usage.storage_mb }} / {{ subscription?.max_storage_mb ?? 0 }} MB
                </p>
            </article>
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
                        <li>Up to {{ plan.max_events }} active event(s)</li>
                        <li>{{ plan.max_storage_mb }} MB object storage</li>
                        <li>Default {{ plan.default_photo_limit_per_session }} photos / guest</li>
                        <li>ZIP export: {{ plan.features.zip_export ? 'Yes' : 'No' }}</li>
                        <li>Staff accounts: {{ plan.features.staff_accounts ? 'Yes' : 'No' }}</li>
                        <li>Custom domain: {{ plan.features.custom_domain ? 'Yes' : 'No' }}</li>
                    </ul>
                </div>

                <button
                    type="button"
                    :disabled="subscription?.plan_code === plan.code"
                    @click="selectPlan(plan.code)"
                    class="mt-5 min-h-10 w-full rounded-xl px-4 py-2 text-xs font-semibold transition"
                    :class="subscription?.plan_code === plan.code
                        ? 'bg-stone-100 text-stone-500 cursor-default'
                        : 'bg-amber-700 text-white hover:bg-amber-800'"
                >
                    {{ subscription?.plan_code === plan.code ? 'Current Plan' : `Switch to ${plan.name}` }}
                </button>
            </article>
        </section>
    </AppLayout>
</template>
