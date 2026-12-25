<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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
const selectedIds = ref([]);

const allVisibleSelected = computed(() => {
    const visible = props.photos.data ?? [];
    return visible.length > 0 && visible.every((p) => selectedIds.value.includes(p.id));
});

function applyFilters() {
    selectedIds.value = [];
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

function toggleSelectAll() {
    if (allVisibleSelected.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = (props.photos.data ?? []).map((p) => p.id);
    }
}

function togglePhoto(photoId) {
    if (selectedIds.value.includes(photoId)) {
        selectedIds.value = selectedIds.value.filter((id) => id !== photoId);
    } else {
        selectedIds.value = [...selectedIds.value, photoId];
    }
}

function bulkAction(nextStatus) {
    if (selectedIds.value.length === 0) return;

    router.post(`/events/${props.event.id}/photos/bulk-moderate`, {
        photo_ids: selectedIds.value,
        status: nextStatus,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            selectedIds.value = [];
        },
    });
}
</script>

<template>
    <Head :title="`Moderation Gallery — ${event.title}`" />
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">Gallery &amp; Moderation</h1>
                <p class="mt-1 text-sm text-stone-600">
                    {{ event.title }} · Timezone: {{ event.timezone }}
                </p>
            </div>
            <Link :href="`/events/${event.id}`" class="text-sm font-medium text-stone-700 hover:underline">
                Back to event
            </Link>
        </div>

        <search class="mt-6 block rounded-2xl border border-stone-200 bg-white p-4">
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

        <div v-if="photos.data.length" class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-200 bg-white px-4 py-3">
            <div class="flex items-center gap-3 text-xs">
                <button
                    type="button"
                    @click="toggleSelectAll"
                    class="min-h-9 rounded-lg border border-stone-300 px-3 py-1 font-semibold text-stone-800 hover:bg-stone-100"
                >
                    {{ allVisibleSelected ? 'Clear All' : `Select All (${photos.data.length})` }}
                </button>
                <span class="font-medium text-stone-600">{{ selectedIds.length }} selected</span>
            </div>

            <div v-if="selectedIds.length > 0" class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    @click="bulkAction('approved')"
                    class="min-h-9 rounded-lg bg-emerald-700 px-3 py-1 text-xs font-semibold text-white hover:bg-emerald-800"
                >
                    Approve Selected
                </button>
                <button
                    type="button"
                    @click="bulkAction('rejected')"
                    class="min-h-9 rounded-lg border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                >
                    Reject Selected
                </button>
                <button
                    type="button"
                    @click="bulkAction('deleted')"
                    class="min-h-9 rounded-lg bg-rose-700 px-3 py-1 text-xs font-semibold text-white hover:bg-rose-800"
                >
                    Delete Selected ({{ selectedIds.length }})
                </button>
            </div>
        </div>

        <section v-if="photos.data.length" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <article
                v-for="photo in photos.data"
                :key="photo.id"
                class="relative overflow-hidden rounded-2xl border bg-white flex flex-col"
                :class="selectedIds.includes(photo.id) ? 'border-amber-700 ring-2 ring-amber-700/30' : 'border-stone-200'"
            >
                <label class="absolute left-2.5 top-2.5 z-10 inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-lg bg-white/95 shadow-sm border border-stone-300">
                    <input
                        type="checkbox"
                        :checked="selectedIds.includes(photo.id)"
                        @change="togglePhoto(photo.id)"
                        :aria-label="`Select photo by ${photo.guest_name}`"
                        class="h-4 w-4 accent-amber-700"
                    >
                </label>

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
