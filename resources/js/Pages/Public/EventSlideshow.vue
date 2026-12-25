<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    event: { type: Object, required: true },
    qrSvg: { type: String, required: true },
    publicUrl: { type: String, required: true },
    policy: { type: Object, required: true },
    photos: { type: Array, default: () => [] },
});

const items = ref([...(props.photos ?? [])]);
const currentIndex = ref(0);
const paused = ref(false);
const intervalSec = ref(6);
const showQrCorner = ref(true);
const stageRef = ref(null);
const isFullscreen = ref(false);

let slideTimer = null;
let pollTimer = null;

const pinForm = useForm({
    access_pin: '',
});

const currentPhoto = computed(() => {
    if (items.value.length === 0) return null;
    const idx = ((currentIndex.value % items.value.length) + items.value.length) % items.value.length;
    return items.value[idx];
});

function nextSlide() {
    if (items.value.length === 0) return;
    currentIndex.value = (currentIndex.value + 1) % items.value.length;
}

function prevSlide() {
    if (items.value.length === 0) return;
    currentIndex.value = (currentIndex.value - 1 + items.value.length) % items.value.length;
}

function restartTimer() {
    clearInterval(slideTimer);
    slideTimer = setInterval(() => {
        if (!paused.value && items.value.length > 1) {
            nextSlide();
        }
    }, intervalSec.value * 1000);
}

function togglePause() {
    paused.value = !paused.value;
}

async function toggleFullscreen() {
    try {
        if (!document.fullscreenElement) {
            await (stageRef.value ?? document.documentElement).requestFullscreen();
            isFullscreen.value = true;
        } else {
            await document.exitFullscreen();
            isFullscreen.value = false;
        }
    } catch {
        isFullscreen.value = Boolean(document.fullscreenElement);
    }
}

function prependIncomingPhoto(photo) {
    if (!items.value.some((existing) => existing.id === photo.id)) {
        items.value.unshift(photo);
        currentIndex.value = 0;
    }
}

async function pollFeed() {
    if (!props.policy.live_gallery_enabled || props.policy.requires_pin_unlock) return;

    const latestId = items.value.reduce((max, item) => Math.max(max, item.id), 0);
    const params = new URLSearchParams();
    if (latestId > 0) params.set('after_id', String(latestId));

    try {
        const res = await fetch(`/e/${props.event.slug}/gallery/feed?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) return;
        const data = await res.json();
        if (Array.isArray(data.photos)) {
            [...data.photos].reverse().forEach(prependIncomingPhoto);
        }
    } catch {
        // Ignore transient network errors during TV display
    }
}

function unlockGallery() {
    pinForm.post(`/e/${props.event.slug}/gallery/unlock`);
}

function onKeyDown(e) {
    if (e.key === 'ArrowRight') nextSlide();
    if (e.key === 'ArrowLeft') prevSlide();
    if (e.key === ' ') {
        e.preventDefault();
        togglePause();
    }
}

onMounted(() => {
    restartTimer();
    window.addEventListener('keydown', onKeyDown);

    if (props.policy.live_gallery_enabled && !props.policy.requires_pin_unlock) {
        if (typeof window !== 'undefined' && window.Echo) {
            try {
                window.Echo.channel(`event.${props.event.slug}.gallery`)
                    .listen('.photo.published', (payload) => {
                        if (payload?.photo) prependIncomingPhoto(payload.photo);
                    });
            } catch {
                // Fallback to polling
            }
        }
        pollTimer = setInterval(pollFeed, 6000);
    }
});

onBeforeUnmount(() => {
    clearInterval(slideTimer);
    clearInterval(pollTimer);
    window.removeEventListener('keydown', onKeyDown);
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
    <Head :title="`TV Slideshow — ${event.title}`" />
    <div
        ref="stageRef"
        class="relative flex h-[100dvh] w-screen flex-col overflow-hidden bg-stone-950 text-white select-none"
    >
        <!-- Top Subtle Event Banner -->
        <header class="z-20 flex items-center justify-between gap-4 bg-gradient-to-b from-black/80 via-black/40 to-transparent px-6 py-4">
            <div>
                <div class="flex items-center gap-2.5">
                    <span
                        v-if="policy.live_gallery_enabled"
                        class="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/40 bg-emerald-500/20 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-200"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                        LIVE BOOTH
                    </span>
                    <span v-if="event.event_date || event.venue_name" class="text-xs text-stone-300">
                        {{ [event.event_date, event.venue_name, event.city].filter(Boolean).join(' · ') }}
                    </span>
                </div>
                <h1 class="mt-0.5 text-xl font-bold tracking-tight sm:text-2xl">{{ event.title }}</h1>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
                <label for="slide-speed" class="sr-only">Slide speed</label>
                <select
                    id="slide-speed"
                    v-model.number="intervalSec"
                    @change="restartTimer"
                    class="rounded-lg border border-white/20 bg-black/50 px-2.5 py-1.5 text-xs text-white"
                >
                    <option :value="4">4s</option>
                    <option :value="6">6s</option>
                    <option :value="10">10s</option>
                </select>
                <button
                    type="button"
                    @click="togglePause"
                    class="rounded-lg border border-white/20 bg-black/50 px-3 py-1.5 font-medium hover:bg-white/10"
                >
                    {{ paused ? '▶ Play' : '⏸ Pause' }}
                </button>
                <button
                    type="button"
                    @click="showQrCorner = !showQrCorner"
                    class="rounded-lg border border-white/20 bg-black/50 px-3 py-1.5 font-medium hover:bg-white/10"
                >
                    {{ showQrCorner ? 'Hide QR' : 'Show QR' }}
                </button>
                <button
                    type="button"
                    @click="toggleFullscreen"
                    class="rounded-lg bg-amber-600 px-3 py-1.5 font-semibold text-white hover:bg-amber-500"
                >
                    {{ isFullscreen ? 'Exit Fullscreen' : 'Fullscreen' }}
                </button>
            </div>
        </header>

        <!-- PIN gate if PIN protected -->
        <main v-if="policy.requires_pin_unlock" class="flex flex-1 items-center justify-center p-6">
            <form @submit.prevent="unlockGallery" class="w-full max-w-sm rounded-2xl border border-white/15 bg-stone-900 p-6 text-center">
                <h2 class="text-lg font-bold">Slideshow PIN Protected</h2>
                <p class="mt-1 text-xs text-stone-400">Enter the event PIN to start the live TV display.</p>
                <input
                    v-model="pinForm.access_pin"
                    type="password"
                    inputmode="numeric"
                    placeholder="Event PIN"
                    required
                    class="mt-4 w-full rounded-xl border border-stone-700 bg-stone-950 px-3.5 py-2.5 text-center text-white"
                >
                <p v-if="pinForm.errors.access_pin" role="alert" class="mt-2 text-xs text-rose-400">
                    {{ pinForm.errors.access_pin }}
                </p>
                <button type="submit" class="mt-4 w-full rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-amber-500">
                    Unlock Slideshow
                </button>
            </form>
        </main>

        <!-- Main Photo Stage -->
        <main v-else class="relative flex flex-1 items-center justify-center px-6 pb-20">
            <template v-if="currentPhoto">
                <img
                    :key="currentPhoto.id"
                    :src="currentPhoto.view_url"
                    :alt="`Photo by ${currentPhoto.guest_name}`"
                    class="max-h-[78dvh] max-w-full rounded-2xl object-contain shadow-2xl transition-opacity duration-500"
                >

                <!-- Prev/Next overlay controls -->
                <button
                    type="button"
                    aria-label="Previous photo"
                    @click="prevSlide"
                    class="absolute left-4 top-1/2 -translate-y-1/2 rounded-full bg-black/45 p-3 text-white/80 hover:bg-black/80 hover:text-white"
                >
                    ‹
                </button>
                <button
                    type="button"
                    aria-label="Next photo"
                    @click="nextSlide"
                    class="absolute right-4 top-1/2 -translate-y-1/2 rounded-full bg-black/45 p-3 text-white/80 hover:bg-black/80 hover:text-white"
                >
                    ›
                </button>
            </template>

            <div v-else class="max-w-md text-center space-y-3">
                <p class="text-xl font-semibold text-stone-200">Waiting for the first guest moment...</p>
                <p class="text-sm text-stone-400">
                    Scan the QR code to capture or upload your wedding photo with custom frames.
                </p>
            </div>
        </main>

        <!-- Bottom Caption & Floating Scannable QR Card -->
        <footer class="pointer-events-none absolute inset-x-0 bottom-0 z-20 flex items-end justify-between gap-4 bg-gradient-to-t from-black/85 via-black/40 to-transparent px-6 py-5">
            <div v-if="currentPhoto" class="pointer-events-auto">
                <p class="text-lg font-bold text-white sm:text-2xl">{{ currentPhoto.guest_name }}</p>
                <p class="text-xs text-stone-300 sm:text-sm">
                    <span v-if="currentPhoto.captured_at">{{ currentPhoto.captured_at }} · </span>
                    Photo {{ currentIndex + 1 }} of {{ items.length }}
                    <span v-if="currentPhoto.caption"> — {{ currentPhoto.caption }}</span>
                </p>
            </div>
            <div v-else class="text-xs text-stone-400">
                WedMoments · Powered by YTCode
            </div>

            <div
                v-if="showQrCorner"
                class="pointer-events-auto flex items-center gap-3 rounded-2xl border border-white/20 bg-white p-2.5 text-stone-900 shadow-2xl"
            >
                <div class="h-24 w-24 shrink-0 [&>svg]:h-full [&>svg]:w-full" v-html="qrSvg"></div>
                <div class="pr-2 max-w-[150px]">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-amber-800">Scan to Join</p>
                    <p class="mt-0.5 text-xs font-semibold leading-snug text-stone-900">
                        Ambil foto &amp; tampil di layar ini!
                    </p>
                    <Link
                        :href="`/e/${event.slug}/gallery`"
                        class="mt-1 inline-block text-[10px] font-medium text-stone-500 underline"
                    >
                        Open gallery
                    </Link>
                </div>
            </div>
        </footer>
    </div>
</template>
