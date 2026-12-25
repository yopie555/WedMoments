<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    event: { type: Object, required: true },
    analytics: { type: Object, required: true },
    sessions: { type: Object, required: true },
    exports: { type: Array, default: () => [] },
    zipExportAllowed: { type: Boolean, default: false },
    canUpdate: { type: Boolean, default: false },
    search: { type: String, default: '' },
});

const q = ref(props.search);

function filterSessions() {
    router.get(`/events/${props.event.id}/insights`, {
        q: q.value || undefined,
    });
}

function revokeSession(session) {
    router.patch(`/events/${props.event.id}/sessions/${session.id}/revoke`, {}, { preserveScroll: true });
}

function addBonusQuota(session, amount = 5) {
    router.patch(`/events/${props.event.id}/sessions/${session.id}/quota`, {
        add_quota: amount,
    }, { preserveScroll: true });
}

function requestExport() {
    router.post(`/events/${props.event.id}/exports`, {}, { preserveScroll: true });
}
</script>

<template>
    <Head :title="`Insights & Sessions — ${event.title}`" />
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">Analytics, Sessions & Album Export</h1>
                <p class="mt-1 text-sm text-stone-600">{{ event.title }} · {{ event.timezone }}</p>
            </div>
            <Link :href="`/events/${event.id}`" class="text-sm font-medium text-stone-700 hover:underline">
                Back to event
            </Link>
        </div>

        <section class="mt-6 grid gap-4 sm:grid-cols-4">
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Guest Sessions</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">{{ analytics.sessions_total }}</p>
                <p class="mt-1 text-xs text-stone-500">{{ analytics.sessions_exhausted }} exhausted</p>
            </article>
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Accepted Photos</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">{{ analytics.accepted_photos }}</p>
                <p class="mt-1 text-xs text-stone-500">{{ analytics.pending_photos }} pending moderation</p>
            </article>
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Rejected Uploads</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">{{ analytics.rejected_uploads }}</p>
                <p class="mt-1 text-xs text-stone-500">Quota protected</p>
            </article>
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Storage Used</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">{{ analytics.storage_mb }} MB</p>
                <p class="mt-1 text-xs text-stone-500">{{ analytics.downloads_count }} downloads logged</p>
            </article>
        </section>

        <div class="mt-8 grid gap-6 lg:grid-cols-3">
            <section class="rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-base font-semibold text-stone-900">Hourly Upload Activity</h2>
                <ul v-if="analytics.hourly_activity.length" class="mt-4 divide-y divide-stone-100 text-sm">
                    <li
                        v-for="row in analytics.hourly_activity"
                        :key="row.hour_bucket"
                        class="flex items-center justify-between py-2"
                    >
                        <span class="font-medium text-stone-800">{{ row.hour_bucket }}:00</span>
                        <span class="rounded-full bg-stone-100 px-2.5 py-0.5 text-xs font-semibold text-stone-800">
                            {{ row.count }} photos
                        </span>
                    </li>
                </ul>
                <p v-else class="mt-3 text-sm text-stone-500">No hourly uploads recorded yet.</p>
            </section>

            <section class="rounded-2xl border border-stone-200 bg-white p-6 lg:col-span-2">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-stone-900">ZIP Album Exports</h2>
                        <p class="text-xs text-stone-500">Processed asynchronously in background queue.</p>
                    </div>
                    <button
                        v-if="canUpdate"
                        type="button"
                        :disabled="!zipExportAllowed"
                        @click="requestExport"
                        class="min-h-10 rounded-xl bg-amber-700 px-4 py-2 text-xs font-semibold text-white hover:bg-amber-800 disabled:opacity-50"
                    >
                        {{ zipExportAllowed ? 'Generate ZIP Album' : 'Upgrade for ZIP Export' }}
                    </button>
                </div>

                <ul v-if="exports.length" class="mt-4 divide-y divide-stone-100 text-sm">
                    <li v-for="exp in exports" :key="exp.id" class="flex items-center justify-between gap-3 py-2.5">
                        <div>
                            <p class="font-medium text-stone-900 capitalize">
                                Export #{{ exp.id }} — {{ exp.status }}
                            </p>
                            <p class="text-xs text-stone-500">
                                {{ exp.created_at }} · {{ exp.photo_count }} photos
                                <span v-if="exp.error_message" class="text-rose-700">· {{ exp.error_message }}</span>
                            </p>
                        </div>
                        <a
                            v-if="exp.download_url"
                            :href="exp.download_url"
                            class="min-h-9 inline-flex items-center rounded-lg bg-stone-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-stone-800"
                        >
                            Download ZIP
                        </a>
                    </li>
                </ul>
                <p v-else class="mt-4 text-sm text-stone-500">No ZIP exports requested yet.</p>
            </section>
        </div>

        <section class="mt-8 rounded-2xl border border-stone-200 bg-white p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <h2 class="text-base font-semibold text-stone-900">Guest Sessions & Quota</h2>
                <search>
                    <form @submit.prevent="filterSessions" class="flex items-center gap-2">
                        <label for="session-q" class="visually-hidden">Search guest sessions</label>
                        <input
                            id="session-q"
                            v-model="q"
                            type="search"
                            placeholder="Search guest name..."
                            class="min-h-10 rounded-xl border border-stone-300 px-3 py-1.5 text-sm"
                        >
                        <button type="submit" class="min-h-10 rounded-xl bg-stone-900 px-4 py-1.5 text-xs font-semibold text-white">
                            Search
                        </button>
                    </form>
                </search>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <caption class="visually-hidden">Guest upload sessions for this event</caption>
                    <thead>
                        <tr class="border-b border-stone-200 text-xs uppercase tracking-wider text-stone-500">
                            <th scope="col" class="py-2 pr-4">Session</th>
                            <th scope="col" class="py-2 pr-4">Guest Name</th>
                            <th scope="col" class="py-2 pr-4">Quota Used</th>
                            <th scope="col" class="py-2 pr-4">Status</th>
                            <th scope="col" class="py-2 pr-4">Last Activity</th>
                            <th scope="col" class="py-2">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="s in sessions.data" :key="s.id">
                            <td class="py-3 pr-4 text-stone-500">#{{ s.id }}</td>
                            <td class="py-3 pr-4 font-medium text-stone-900">{{ s.guest_name }}</td>
                            <td class="py-3 pr-4 text-stone-700">{{ s.photo_count }} / {{ s.photo_limit }}</td>
                            <td class="py-3 pr-4 text-stone-700">{{ s.status_label }}</td>
                            <td class="py-3 pr-4 text-xs text-stone-500">{{ s.last_activity_at }}</td>
                            <td class="py-3">
                                <div v-if="canUpdate" class="flex flex-wrap items-center gap-1.5">
                                    <button
                                        v-if="s.status !== 'revoked'"
                                        type="button"
                                        @click="addBonusQuota(s, 5)"
                                        class="min-h-8 rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-800 hover:bg-emerald-100"
                                    >
                                        +5 Quota
                                    </button>
                                    <button
                                        v-if="s.status !== 'revoked'"
                                        type="button"
                                        @click="revokeSession(s)"
                                        class="min-h-8 rounded-lg border border-rose-200 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50"
                                    >
                                        Revoke
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AppLayout>
</template>
