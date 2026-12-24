<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    events: { type: Object, required: true },
    canCreate: { type: Boolean, default: false },
});
</script>

<template>
    <Head title="Events" />
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">Events</h1>
                <p class="mt-1 text-sm text-stone-600">
                    Manage event landing pages, QR codes, and guest upload policies.
                </p>
            </div>
            <Link
                v-if="canCreate"
                href="/events/create"
                class="min-h-11 inline-flex items-center rounded-xl bg-amber-700 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-800"
            >
                Create Event
            </Link>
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
                        <span class="rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-medium text-stone-700">
                            {{ event.status_label }}
                        </span>
                    </div>
                    <p v-if="event.subtitle" class="mt-1 text-sm text-stone-600">{{ event.subtitle }}</p>
                    <p class="mt-3 text-xs text-stone-500">
                        {{ event.event_date || 'Date TBD' }} · {{ event.timezone }}
                    </p>
                    <p class="mt-1 text-xs text-stone-500">
                        Quota: {{ event.photo_limit_per_session }} photos · QR scans: {{ event.qr_scan_count }}
                    </p>
                </div>

                <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-stone-100 pt-4">
                    <Link
                        :href="`/events/${event.id}`"
                        class="min-h-10 inline-flex items-center rounded-lg bg-stone-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-stone-800"
                    >
                        Manage & QR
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
                Create your first wedding or event to generate a scannable QR code and guest landing page.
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
