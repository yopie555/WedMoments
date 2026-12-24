<script setup>
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    tenants: { type: Object, required: true },
    plans: { type: Array, default: () => [] },
});

function changeStatus(tenant, event) {
    router.patch(`/admin/tenants/${tenant.id}/status`, { status: event.target.value }, { preserveScroll: true });
}

function changePlan(tenant, event) {
    router.patch(`/admin/tenants/${tenant.id}/plan`, { plan_code: event.target.value }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Platform Tenants" />
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-stone-950">Platform Tenant Directory</h1>
            <p class="mt-1 text-sm text-stone-600">
                Super Admin overview and governance of all customer workspaces and plans.
            </p>
        </div>

        <section class="mt-6 rounded-2xl border border-stone-200 bg-white p-6">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <caption class="visually-hidden">Registered WedMoments tenants</caption>
                    <thead>
                        <tr class="border-b border-stone-200 text-xs uppercase tracking-wider text-stone-500">
                            <th scope="col" class="py-2 pr-4">Workspace</th>
                            <th scope="col" class="py-2 pr-4">Owner</th>
                            <th scope="col" class="py-2 pr-4">Plan</th>
                            <th scope="col" class="py-2 pr-4">Events / Members</th>
                            <th scope="col" class="py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="tenant in tenants.data" :key="tenant.id">
                            <td class="py-3 pr-4">
                                <div class="font-medium text-stone-900">{{ tenant.name }}</div>
                                <div class="text-xs text-stone-500">{{ tenant.slug }}</div>
                            </td>
                            <td class="py-3 pr-4 text-stone-700">
                                {{ tenant.owner?.name ?? '—' }}
                            </td>
                            <td class="py-3 pr-4">
                                <label :for="`plan-${tenant.id}`" class="visually-hidden">Plan for {{ tenant.name }}</label>
                                <select
                                    :id="`plan-${tenant.id}`"
                                    :value="tenant.plan_code"
                                    @change="changePlan(tenant, $event)"
                                    class="min-h-9 rounded-lg border border-stone-300 bg-white px-2.5 py-1 text-xs capitalize"
                                >
                                    <option v-for="p in plans" :key="p.code" :value="p.code">{{ p.name }}</option>
                                </select>
                            </td>
                            <td class="py-3 pr-4 text-stone-700">
                                {{ tenant.events_count }} events · {{ tenant.members_count }} members
                            </td>
                            <td class="py-3">
                                <label :for="`status-${tenant.id}`" class="visually-hidden">Status for {{ tenant.name }}</label>
                                <select
                                    :id="`status-${tenant.id}`"
                                    :value="tenant.status"
                                    @change="changeStatus(tenant, $event)"
                                    class="min-h-9 rounded-lg border border-stone-300 bg-white px-2.5 py-1 text-xs capitalize"
                                >
                                    <option value="active">Active</option>
                                    <option value="suspended">Suspended</option>
                                    <option value="archived">Archived</option>
                                </select>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AppLayout>
</template>
