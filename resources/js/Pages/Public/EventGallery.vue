<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    event: { type: Object, required: true },
    policy: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    hourBuckets: { type: Array, default: () => [] },
    photos: { type: [Object, Array], default: () => ({ data: [] }) },
});

const items = ref(Array.isArray(props.photos) ? [] : [...(props.photos.data ?? [])]);
const searchQuery = ref(props.filters.q || '');
const selectedBucket = ref(props.filters.hour_bucket || '');
const activePhoto = ref(null);
const lightboxRef = ref(null);
const liveConnected = ref(false);
let pollTimer = null;

const pinForm = useForm({
    access_pin: '',
});

function unlockGallery() {
    pinForm.post(`/e/${props.event.slug}/gallery/unlock`);
}

function applyFilters() {
    router.get(
        `/e/${props.event.slug}/gallery`,
        {
            q: searchQuery.value || undefined,
            hour_bucket: selectedBucket.value || undefined,
        },
        { preserveState: false },
    );
}

function openLightbox(photo) {
    activePhoto.value = photo;
    lightboxRef.value?.showModal();
}

function closeLightbox() {
    lightboxRef.value?.close();
    activePhoto.value = null;
}

function prependIncomingPhoto(photo) {
    if (!items.value.some((existing) => existing.id === photo.id)) {
        items.value.unshift(photo);
    }
}

async function pollFeed() {
    if (!props.policy.live_gallery_enabled || props.policy.requires_pin_unlock) {
        return;
    }

    const latestId = items.value.reduce((max, item) => Math.max(max, item.id), 0);
    const params = new URLSearchParams();
    if (latestId > 0) {
        params.set('after_id', String(latestId));
    }
    if (searchQuery.value) {
        params.set('q', searchQuery.value);
    }
    if (selectedBucket.value) {
        params.set('hour_bucket', selectedBucket.value);
    }

    try {
        const res = await fetch(`/e/${props.event.slug}/gallery/feed?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) {
            return;
        }
        const data = await res.json();
        if (Array.isArray(data.photos)) {
            [...data.photos].reverse().forEach(prependIncomingPhoto);
        }
    } catch {
        // Graceful fallback: keep current gallery usable when connectivity drops
    }
}

onMounted(() => {
    if (!props.policy.live_gallery_enabled || props.policy.requires_pin_unlock) {
        return;
    }

    if (typeof window !== 'undefined' && window.Echo) {
        try {
            window.Echo.channel(`event.${props.event.slug}.gallery`)
                .listen('.photo.published', (payload) => {
                    if (payload?.photo) {
                        prependIncomingPhoto(payload.photo);
                    }
                });
            liveConnected.value = true;
        } catch {
            liveConnected.value = false;
        }
    }

    pollTimer = setInterval(pollFeed, 10000);
});

onBeforeUnmount(() => {
    if (pollTimer) {
        clearInterval(pollTimer);
    }
    if (typeof window !== 'undefined' && window.Echo) {
        try {
            window.Echo.leave(`event.${props.event.slug}.gallery`);
        } catch {
            // ignore
        }
    }
});
</script>

<template>
    <Head :title="`Gallery — ${event.title}`" />
    <div class="min-h-screen bg-stone-50 text-stone-900 flex flex-col">
        <header class="border-b border-stone-200 bg-white">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                <div>
                    <Link :href="`/e/${event.slug}`" class="text-xs font-semibold text-amber-800 hover:underline">
                        ← Back to Upload Booth
                    </Link>
                    <h1 class="text-lg font-bold tracking-tight text-stone-950">{{ event.title }} — Event Gallery</h1>
                </div>

                <div class="flex items-center gap-2 text-xs">
                    <Link
                        :href="`/e/${event.slug}/slideshow`"
                        class="rounded-full border border-stone-300 bg-white px-3 py-1 font-semibold text-stone-800 hover:bg-stone-100"
                    >
                        TV Slideshow
                    </Link>
                    <span
                        v-if="policy.live_gallery_enabled"
                        class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 font-semibold text-emerald-800 border border-emerald-200"
                    >
                        <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                        Live Gallery
                    </span>
                    <span class="rounded-full bg-stone-100 px-3 py-1 font-medium text-stone-700">
                        {{ event.timezone }}
                    </span>
                </div>
            </div>
        </header>

        <main id="main-content" class="mx-auto w-full max-w-6xl flex-1 px-4 py-6 sm:px-6">
            <!-- PIN Unlock Gate -->
            <section v-if="policy.requires_pin_unlock" class="mx-auto max-w-md rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-lg font-semibold text-stone-900">PIN Required to View Gallery</h2>
                <p class="mt-1 text-sm text-stone-600">Enter the event PIN provided by the organizer.</p>
                <form @submit.prevent="unlockGallery" class="mt-4 space-y-4">
                    <div>
                        <label for="gallery-pin" class="block text-sm font-medium text-stone-800">Event PIN</label>
                        <input
                            id="gallery-pin"
                            v-model="pinForm.access_pin"
                            type="password"
                            inputmode="numeric"
                            required
                            class="mt-1 min-h-12 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-base"
                        >
                        <p v-if="pinForm.errors.access_pin" role="alert" class="mt-1 text-sm text-rose-700">
                            {{ pinForm.errors.access_pin }}
                        </p>
                    </div>
                    <button
                        type="submit"
                        :disabled="pinForm.processing"
                        class="min-h-11 w-full rounded-xl bg-amber-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-amber-800"
                    >
                        Unlock Gallery
                    </button>
                </form>
            </section>

            <template v-else>
                <search class="mb-6 rounded-2xl border border-stone-200 bg-white p-4">
                    <form @submit.prevent="applyFilters" class="flex flex-wrap items-end gap-3">
                        <div class="min-w-48 flex-1">
                            <label for="gallery-search" class="block text-xs font-medium text-stone-700">
                                Search by guest name
                            </label>
                            <input
                                id="gallery-search"
                                v-model="searchQuery"
                                type="search"
                                placeholder="Guest name..."
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 px-3 py-2 text-base"
                            >
                        </div>

                        <div class="min-w-44">
                            <label for="gallery-hour" class="block text-xs font-medium text-stone-700">
                                Time slot ({{ event.timezone }})
                            </label>
                            <select
                                id="gallery-hour"
                                v-model="selectedBucket"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-base"
                            >
                                <option value="">All hours</option>
                                <option v-for="bucket in hourBuckets" :key="bucket" :value="bucket">
                                    {{ bucket }}:00
                                </option>
                            </select>
                        </div>

                        <button
                            type="submit"
                            class="min-h-11 rounded-xl bg-stone-900 px-5 py-2 text-sm font-semibold text-white hover:bg-stone-800"
                        >
                            Filter
                        </button>
                    </form>
                </search>

                <ul v-if="items.length" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    <li
                        v-for="photo in items"
                        :key="photo.id"
                        class="group overflow-hidden rounded-2xl border border-stone-200 bg-white"
                    >
                        <button
                            type="button"
                            @click="openLightbox(photo)"
                            class="block w-full text-left focus-visible:outline-none"
                        >
                            <img
                                :src="photo.thumb_url"
                                :alt="`Photo by ${photo.guest_name}`"
                                loading="lazy"
                                class="aspect-square w-full object-cover transition-transform duration-200 group-hover:scale-[1.02]"
                            >
                        </button>
                        <div class="flex items-center justify-between gap-2 p-3">
                            <div class="min-w-0">
                                <p class="truncate text-xs font-semibold text-stone-900">{{ photo.guest_name }}</p>
                                <p v-if="photo.captured_at" class="text-[11px] text-stone-500">{{ photo.captured_at }}</p>
                            </div>
                            <a
                                v-if="photo.download_url"
                                :href="photo.download_url"
                                class="shrink-0 rounded-lg border border-stone-300 px-2.5 py-1 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                            >
                                Save
                            </a>
                        </div>
                    </li>
                </ul>

                <div v-else class="rounded-2xl border border-dashed border-stone-300 bg-white p-12 text-center">
                    <h2 class="text-base font-semibold text-stone-900">No published photos yet</h2>
                    <p class="mt-1 text-sm text-stone-600">
                        Be the first to capture a moment or check back shortly.
                    </p>
                </div>
            </template>
        </main>

        <dialog
            ref="lightboxRef"
            aria-labelledby="lightbox-guest-name"
            class="m-auto max-w-3xl rounded-2xl border border-stone-200 bg-white p-0 shadow-2xl backdrop:bg-black/75"
            @click.self="closeLightbox"
        >
            <div v-if="activePhoto" class="flex flex-col">
                <div class="flex items-center justify-between border-b border-stone-200 px-4 py-3">
                    <div>
                        <h2 id="lightbox-guest-name" class="text-sm font-semibold text-stone-900">
                            {{ activePhoto.guest_name }}
                        </h2>
                        <p v-if="activePhoto.captured_at" class="text-xs text-stone-500">{{ activePhoto.captured_at }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <a
                            v-if="activePhoto.download_url"
                            :href="activePhoto.download_url"
                            class="min-h-10 inline-flex items-center rounded-lg bg-amber-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-800"
                        >
                            Download
                        </a>
                        <button
                            type="button"
                            @click="closeLightbox"
                            class="min-h-10 rounded-lg border border-stone-300 px-3 py-1.5 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                        >
                            Close
                        </button>
                    </div>
                </div>
                <img
                    :src="activePhoto.view_url"
                    :alt="`Full photo by ${activePhoto.guest_name}`"
                    class="max-h-[75vh] w-full object-contain bg-stone-950"
                >
                <p v-if="activePhoto.caption" class="px-4 py-3 text-sm text-stone-700">{{ activePhoto.caption }}</p>
            </div>
        </dialog>

        <footer class="py-6 text-center text-xs text-stone-500">
            WedMoments — Every Moment Deserves to Be Remembered · Powered by <span class="font-semibold text-stone-700">YTCode</span>
        </footer>
    </div>
</template>
