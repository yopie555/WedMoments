<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    event: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    hourBuckets: { type: Array, default: () => [] },
    templates: { type: Array, default: () => [] },
    photos: { type: Object, required: true },
});

const q = ref(props.filters.q || '');
const status = ref(props.filters.status || 'all');
const hourBucket = ref(props.filters.hour_bucket || '');
const templateId = ref(props.filters.template_id || '');

function applyFilters() {
    router.get(`/events/${props.event.id}/gallery`, {
        q: q.value || undefined,
        status: status.value !== 'all' ? status.value : undefined,
        hour_bucket: hourBucket.value || undefined,
        template_id: templateId.value || undefined,
    });
}

function setStatus(photo, nextStatus) {
    router.patch(`/events/${props.event.id}/photos/${photo.id}/moderate`, {
        status: nextStatus,
    }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="`Moderation Gallery — ${event.title}`" />
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">Gallery & Moderation</h1>
                <p class="mt-1 text-sm text-stone-600">
                    {{ event.title }} · Timezone: {{ event.timezone }}
                </p>
            </div>
            <Link :href="`/events/${event.id}`" class="text-sm font-medium text-stone-700 hover:underline">
                Back to event
            </Link>
        </div>

        <search class="mt-6 rounded-2xl border border-stone-200 bg-white p-4">
            <form @submit.prevent="applyFilters" class="grid gap-3 sm:grid-cols-5">
                <div>
                    <label for="mod-q" class="block text-xs font-medium text-stone-700">Guest name</label>
                    <input id="mod-q" v-model="q" type="search" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm">
                </div>
                <div>
                    <label for="mod-status" class="block text-xs font-medium text-stone-700">Status</label>
                    <select id="mod-status" v-model="status" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-3 py-1.5 text-sm">
                        <option value="all">All</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
                <div>
                    <label for="mod-hour" class="block text-xs font-medium text-stone-700">Hour bucket</label>
                    <select id="mod-hour" v-model="hourBucket" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-3 py-1.5 text-sm">
                        <option value="">All hours</option>
                        <option v-for="b in hourBuckets" :key="b" :value="b">{{ b }}:00</option>
                    </select>
                </div>
                <div>
                    <label for="mod-tpl" class="block text-xs font-medium text-stone-700">Template</label>
                    <select id="mod-tpl" v-model="templateId" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-3 py-1.5 text-sm">
                        <option value="">All frames</option>
                        <option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                </div>
                <div class="flex items-end">
                    <button type="submit" class="min-h-10 w-full rounded-xl bg-stone-900 px-4 py-1.5 text-sm font-semibold text-white hover:bg-stone-800">
                        Apply Filters
                    </button>
                </div>
            </form>
        </search>

        <section v-if="photos.data.length" class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <article v-for="photo in photos.data" :key="photo.id" class="overflow-hidden rounded-2xl border border-stone-200 bg-white flex flex-col">
                <a :href="photo.full_url" target="_blank" rel="noopener noreferrer">
                    <img :src="photo.thumb_url" :alt="`Photo by ${photo.guest_name}`" class="aspect-square w-full object-cover">
                </a>
                <div class="p-3.5 space-y-2 flex-1 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <p class="truncate text-sm font-semibold text-stone-900">{{ photo.guest_name }}</p>
                            <span class="rounded bg-stone-100 px-1.5 py-0.5 text-[11px] font-medium text-stone-700">
                                Session #{{ photo.guest_session_id }}
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs text-stone-500">
                            {{ photo.captured_at }} ({{ photo.time_source }}) · {{ photo.status_label }}
                        </p>
                        <p v-if="photo.template_name" class="text-[11px] text-amber-800">Frame: {{ photo.template_name }}</p>
                    </div>

                    <div class="flex flex-wrap gap-1.5 pt-2 border-t border-stone-100">
                        <button
                            v-if="photo.status !== 'approved'"
                            type="button"
                            @click="setStatus(photo, 'approved')"
                            class="min-h-8 rounded-lg bg-emerald-700 px-2.5 py-1 text-xs font-semibold text-white hover:bg-emerald-800"
                        >
                            Approve
                        </button>
                        <button
                            v-if="photo.status !== 'rejected'"
                            type="button"
                            @click="setStatus(photo, 'rejected')"
                            class="min-h-8 rounded-lg border border-amber-300 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                        >
                            Reject
                        </button>
                        <button
                            type="button"
                            @click="setStatus(photo, 'deleted')"
                            class="min-h-8 rounded-lg border border-rose-200 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50"
                        >
                            Delete
                        </button>
                    </div>
                </div>
            </article>
        </section>

        <p v-else class="mt-8 rounded-2xl border border-dashed border-stone-300 bg-white p-10 text-center text-sm text-stone-500">
            No photos match the current filters.
        </p>
    </AppLayout>
</template>
