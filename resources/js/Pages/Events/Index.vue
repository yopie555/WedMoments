<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    events: { type: Object, required: true },
    canCreate: { type: Boolean, default: false },
    isPlatformView: { type: Boolean, default: false },
    workspaces: { type: Array, default: () => [] },
    filterTenantId: { type: Number, default: null },
});

function filterByWorkspace(e) {
    const val = e.target.value;
    router.get('/events', val ? { tenant_id: val } : {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Events" />
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">
                    {{ isPlatformView ? 'All Platform Events' : 'Events' }}
                </h1>
                <p class="mt-1 text-sm text-stone-600">
                    {{ isPlatformView
                        ? 'Inspect any partner WO event, guest photos, QR codes, and Twibbon frames across the platform.'
                        : 'Manage event landing pages, QR codes, and guest upload policies.' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <div v-if="isPlatformView && workspaces.length">
                    <label for="ev-ws-filter" class="visually-hidden">Filter by workspace</label>
                    <select
                        id="ev-ws-filter"
                        :value="filterTenantId ?? ''"
                        @change="filterByWorkspace"
                        class="min-h-11 rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-800"
                    >
                        <option value="">All Workspaces</option>
                        <option v-for="ws in workspaces" :key="ws.id" :value="ws.id">{{ ws.name }}</option>
                    </select>
                </div>
                <Link
                    v-if="canCreate"
                    href="/events/create"
                    class="min-h-11 inline-flex items-center rounded-xl bg-amber-700 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-800"
                >
                    Create Event
                </Link>
            </div>
        </div>

        <section v-if="events.data.length" class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <article
                v-for="event in events.data"
                :key="event.id"
                class="flex flex-col justify-between rounded-2xl border border-stone-200 bg-white p-5"
            >
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <h2 class="text-lg font-semibold text-stone-950">
                            <Link :href="`/events/${event.id}`" class="hover:underline">
                                {{ event.title }}
                            </Link>
                        </h2>
                        <span class="shrink-0 rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-medium text-stone-700">
                            {{ event.status_label }}
                        </span>
                    </div>
                    <p v-if="isPlatformView && event.tenant_name" class="mt-1 text-xs font-semibold text-amber-800">
                        {{ event.tenant_name }}<span v-if="event.city"> · {{ event.city }}</span>
                    </p>
                    <p v-if="event.subtitle" class="mt-1 text-sm text-stone-600">{{ event.subtitle }}</p>
                    <p class="mt-3 text-xs text-stone-500">
                        {{ event.event_date || 'Date TBD' }} · {{ event.timezone }}
                    </p>
                    <p class="mt-1 text-xs text-stone-500">
                        Photos: {{ event.photos_count }} · Quota: {{ event.photo_limit_per_session }}/guest · QR scans: {{ event.qr_scan_count }}
                    </p>
                </div>

                <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-stone-100 pt-4">
                    <Link
                        :href="`/events/${event.id}/gallery`"
                        class="min-h-10 inline-flex items-center rounded-lg bg-amber-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-800"
                    >
                        Photos ({{ event.photos_count }})
                    </Link>
                    <Link
                        :href="`/events/${event.id}`"
                        class="min-h-10 inline-flex items-center rounded-lg bg-stone-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-stone-800"
                    >
                        Manage &amp; QR
                    </Link>
                    <a
                        :href="event.public_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="min-h-10 inline-flex items-center rounded-lg border border-stone-300 px-3 py-1.5 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                    >
                        Guest Page
                    </a>
                </div>
            </article>
        </section>

        <section v-else class="mt-8 rounded-2xl border border-dashed border-stone-300 bg-white p-10 text-center">
            <h2 class="text-lg font-semibold text-stone-900">No events created yet</h2>
            <p class="mt-1 text-sm text-stone-600">
                {{ isPlatformView
                    ? 'No events found for the selected workspace yet.'
                    : 'Create your first wedding or event to generate a scannable QR code and guest landing page.' }}
            </p>
            <Link
                v-if="canCreate"
                href="/events/create"
                class="mt-5 inline-flex min-h-11 items-center rounded-xl bg-amber-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-amber-800"
            >
                Create Event
            </Link>
        </section>
    </AppLayout>
</template>
