<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppLayout from '../Layouts/AppLayout.vue';

const props = defineProps({
    subscription: { type: Object, default: null },
    activeEventsCount: { type: Number, default: 0 },
    eventCredits: { type: Number, default: 0 },
    recentEvents: { type: Array, default: () => [] },
    memberCount: { type: Number, default: 0 },
    recentAuditLogs: { type: Array, default: () => [] },
    platformSummary: { type: Object, default: null },
    platformFilters: { type: Object, default: null },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const activeTenant = computed(() => page.props.activeTenant ?? null);

const filterCity = ref(props.platformFilters?.city ?? '');
const filterOwnerId = ref(props.platformFilters?.owner_id ? String(props.platformFilters.owner_id) : '');

watch(
    () => props.platformFilters,
    (next) => {
        filterCity.value = next?.city ?? '';
        filterOwnerId.value = next?.owner_id ? String(next.owner_id) : '';
    },
);

function applyPlatformFilters() {
    router.get('/dashboard', {
        city: filterCity.value || undefined,
        owner_id: filterOwnerId.value || undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function resetPlatformFilters() {
    filterCity.value = '';
    filterOwnerId.value = '';
    router.get('/dashboard', {}, { preserveScroll: true });
}

function formatIdr(amount) {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount || 0);
}
</script>

<template>
    <Head title="Dashboard" />
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">
                    {{ activeTenant ? activeTenant.name : 'Platform Overview' }}
                </h1>
                <p class="mt-1 text-sm text-stone-600">
                    {{ platformSummary
                        ? 'Cross-tenant overview of partner Wedding Organizers, active events, and event credit revenue.'
                        : 'Manage your wedding and event photo booths, QR codes, and gallery policies.' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <Link
                    v-if="activeTenant"
                    href="/events/create"
                    class="min-h-11 inline-flex items-center rounded-xl bg-amber-700 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-800"
                >
                    New Event
                </Link>
                <Link
                    v-if="activeTenant"
                    :href="`/tenants/${activeTenant.id}/settings`"
                    class="min-h-11 inline-flex items-center rounded-xl border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-800 hover:bg-stone-100"
                >
                    Workspace Settings
                </Link>
                <Link
                    v-else-if="user?.is_super_admin"
                    href="/admin/tenants"
                    class="min-h-11 inline-flex items-center rounded-xl bg-amber-700 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-800"
                >
                    Manage Partner WOs &amp; Credits
                </Link>
            </div>
        </div>

        <search v-if="platformSummary && platformFilters" class="mt-6 block rounded-2xl border border-stone-200 bg-white p-4">
            <form @submit.prevent="applyPlatformFilters" class="grid gap-3 sm:grid-cols-4">
                <div>
                    <label for="dash-city" class="block text-xs font-medium text-stone-700">Filter by City (Kota)</label>
                    <select
                        id="dash-city"
                        v-model="filterCity"
                        @change="applyPlatformFilters"
                        class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-3 py-1.5 text-sm text-stone-900"
                    >
                        <option value="">All cities</option>
                        <option v-for="c in platformFilters.cities" :key="c" :value="c">{{ c }}</option>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label for="dash-owner" class="block text-xs font-medium text-stone-700">Filter by Owner Account (WO)</label>
                    <select
                        id="dash-owner"
                        v-model="filterOwnerId"
                        @change="applyPlatformFilters"
                        class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-3 py-1.5 text-sm text-stone-900"
                    >
                        <option value="">All owner accounts</option>
                        <option v-for="owner in platformFilters.owners" :key="owner.id" :value="String(owner.id)">
                            {{ owner.name }} ({{ owner.email }})
                        </option>
                    </select>
                </div>

                <div class="flex items-end gap-2">
                    <button
                        type="submit"
                        class="min-h-10 flex-1 rounded-xl bg-stone-900 px-4 py-1.5 text-sm font-semibold text-white hover:bg-stone-800"
                    >
                        Filter
                    </button>
                    <button
                        v-if="filterCity || filterOwnerId"
                        type="button"
                        @click="resetPlatformFilters"
                        class="min-h-10 rounded-xl border border-stone-300 bg-white px-3 py-1.5 text-sm font-medium text-stone-700 hover:bg-stone-100"
                    >
                        Reset
                    </button>
                </div>
            </form>
        </search>

        <section v-if="platformSummary" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Workspaces / Partner WOs</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">{{ platformSummary.active_tenants }}</p>
                <p class="mt-1 text-xs text-stone-600">
                    {{ platformSummary.total_tenants }} matching workspace(s) ·
                    <Link href="/admin/tenants" class="font-medium text-amber-800 hover:underline">Manage</Link>
                </p>
            </article>

            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Platform Events</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">{{ platformSummary.total_events }}</p>
                <p class="mt-1 text-xs text-stone-600">
                    {{ platformSummary.active_events }} active right now
                </p>
            </article>

            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Guest Photos Stored</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">{{ platformSummary.total_photos }}</p>
                <p class="mt-1 text-xs text-stone-600">
                    Non-deleted photos in scope
                </p>
            </article>

            <article class="rounded-2xl border border-amber-200 bg-amber-50/70 p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-amber-900">Credits &amp; Top-Up Revenue</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">{{ formatIdr(platformSummary.total_revenue_idr) }}</p>
                <p class="mt-1 text-xs text-stone-700">
                    {{ platformSummary.total_credits_remaining }} unused credit(s) in scope
                </p>
            </article>
        </section>

        <section v-else class="mt-6 grid gap-4 sm:grid-cols-3">
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Plan</p>
                <p class="mt-2 text-2xl font-bold capitalize text-stone-950">
                    {{ subscription?.plan_code ?? 'None' }}
                </p>
                <p class="mt-1 text-xs text-stone-600">
                    Default session quota: {{ subscription?.default_photo_limit_per_session ?? 10 }} photos
                </p>
            </article>

            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Event Credits</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">
                    {{ eventCredits }}
                </p>
                <p class="mt-1 text-xs text-stone-600">
                    {{ activeEventsCount }} active event(s) ·
                    <Link v-if="activeTenant" :href="`/tenants/${activeTenant.id}/billing`" class="font-medium text-amber-800 hover:underline">
                        Credits &amp; usage
                    </Link>
                </p>
            </article>

            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Team Members</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">
                    {{ memberCount }}
                </p>
                <p class="mt-1 text-xs text-stone-600">
                    Timezone: {{ activeTenant?.default_timezone ?? 'Asia/Jakarta' }}
                </p>
            </article>
        </section>

        <section class="mt-8 grid gap-6 lg:grid-cols-2">
            <div class="rounded-2xl border border-stone-200 bg-white p-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-stone-900">
                        {{ platformSummary ? 'Recent Platform Events' : 'Recent Events' }}
                    </h2>
                    <Link
                        :href="activeTenant ? '/events' : '/admin/tenants'"
                        class="text-xs font-semibold text-amber-800 hover:underline"
                    >
                        {{ activeTenant ? 'Manage all' : 'Open Admin Console' }}
                    </Link>
                </div>
                <ul v-if="recentEvents.length" class="mt-4 divide-y divide-stone-100 text-sm">
                    <li v-for="item in recentEvents" :key="item.id" class="flex items-center justify-between gap-2 py-2.5">
                        <div>
                            <Link :href="`/events/${item.id}`" class="font-medium text-stone-900 hover:underline">
                                {{ item.title }}
                            </Link>
                            <p class="text-xs text-stone-500">
                                <span v-if="item.tenant_name" class="font-medium text-stone-700">{{ item.tenant_name }} · </span>
                                <span v-if="item.city">{{ item.city }} · </span>
                                {{ item.event_date || 'Date TBD' }} · {{ item.timezone }}
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <Link
                                :href="`/events/${item.id}/gallery`"
                                class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-900 hover:bg-amber-200"
                            >
                                Photos
                            </Link>
                            <span class="rounded-full bg-stone-100 px-2.5 py-1 text-xs font-medium text-stone-700">
                                {{ item.status_label }}
                            </span>
                        </div>
                    </li>
                </ul>
                <p v-else class="mt-3 text-sm text-stone-500">
                    {{ platformSummary ? 'No events match the selected filter.' : 'No events yet. Create your first event to generate a guest QR code.' }}
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-base font-semibold text-stone-900">
                    {{ platformSummary ? 'Recent Platform Activity' : 'Recent Workspace Activity' }}
                </h2>
                <ul v-if="recentAuditLogs.length" class="mt-4 divide-y divide-stone-100 text-sm">
                    <li v-for="entry in recentAuditLogs" :key="entry.id" class="flex items-center justify-between gap-2 py-2.5">
                        <div>
                            <span class="font-medium text-stone-800">{{ entry.action }}</span>
                            <span v-if="entry.tenant_name" class="ml-1.5 text-xs text-stone-500">({{ entry.tenant_name }})</span>
                        </div>
                        <span class="shrink-0 text-xs text-stone-500">{{ entry.created_at }}</span>
                    </li>
                </ul>
                <p v-else class="mt-3 text-sm text-stone-500">
                    No activity recorded yet.
                </p>
            </div>
        </section>
    </AppLayout>
</template>
