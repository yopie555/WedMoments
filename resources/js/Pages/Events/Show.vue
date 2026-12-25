<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    event: { type: Object, required: true },
    setting: { type: Object, default: null },
    canUpdate: { type: Boolean, default: false },
    statuses: { type: Array, default: () => [] },
});

const copied = ref(false);

async function copyUrl() {
    try {
        await navigator.clipboard.writeText(props.event.public_url);
        copied.value = true;
        setTimeout(() => {
            copied.value = false;
        }, 2000);
    } catch {
        copied.value = false;
    }
}

function changeStatus(e) {
    router.patch(`/events/${props.event.id}/status`, {
        status: e.target.value,
    });
}
</script>

<template>
    <Head :title="event.title" />
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-amber-800">
                    {{ event.status_label }}
                </p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-stone-950">{{ event.title }}</h1>
                <p v-if="event.subtitle" class="mt-1 text-sm text-stone-600">{{ event.subtitle }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <Link
                    :href="`/events/${event.id}/insights`"
                    class="min-h-11 inline-flex items-center rounded-xl border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-800 hover:bg-stone-100"
                >
                    Sessions & Export
                </Link>
                <Link
                    :href="`/events/${event.id}/gallery`"
                    class="min-h-11 inline-flex items-center rounded-xl border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-800 hover:bg-stone-100"
                >
                    Moderate Gallery
                </Link>
                <a
                    :href="`/e/${event.slug}/slideshow`"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="min-h-11 inline-flex items-center rounded-xl border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-800 hover:bg-stone-100"
                >
                    TV Slideshow
                </a>
                <a
                    :href="event.public_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="min-h-11 inline-flex items-center rounded-xl border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-800 hover:bg-stone-100"
                >
                    Open Guest Landing
                </a>
                <Link
                    v-if="canUpdate"
                    :href="`/events/${event.id}/templates`"
                    class="min-h-11 inline-flex items-center rounded-xl border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-800 hover:bg-stone-100"
                >
                    Twibbon Studio
                </Link>
                <Link
                    v-if="canUpdate"
                    :href="`/events/${event.id}/edit`"
                    class="min-h-11 inline-flex items-center rounded-xl bg-amber-700 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-800"
                >
                    Edit Settings
                </Link>
            </div>
        </div>

        <div class="mt-8 grid gap-6 lg:grid-cols-3">
            <section class="rounded-2xl border border-stone-200 bg-white p-6 text-center">
                <h2 class="text-base font-semibold text-stone-900">Event QR Code</h2>
                <p class="mt-1 text-xs text-stone-500">Scans tracked: {{ event.qr_scan_count }}</p>

                <div
                    class="mx-auto mt-4 inline-block rounded-2xl border border-stone-200 bg-white p-3"
                    role="img"
                    :aria-label="`QR code for ${event.title}`"
                    v-html="event.qr_svg"
                ></div>

                <div class="mt-4 flex flex-col gap-2">
                    <Link
                        :href="`/events/${event.id}/qr-card`"
                        class="min-h-11 inline-flex items-center justify-center rounded-xl bg-amber-700 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-800"
                    >
                        Printable QR Card / Poster
                    </Link>
                    <a
                        :href="`/events/${event.id}/qr`"
                        class="min-h-11 inline-flex items-center justify-center rounded-xl bg-stone-900 px-4 py-2 text-sm font-semibold text-white hover:bg-stone-800"
                    >
                        Download SVG QR
                    </a>
                    <button
                        type="button"
                        @click="copyUrl"
                        class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-700 hover:bg-stone-100"
                    >
                        {{ copied ? 'Link copied!' : 'Copy Guest URL' }}
                    </button>
                </div>
                <p class="mt-3 break-all text-xs text-stone-500">{{ event.public_url }}</p>
            </section>

            <section class="space-y-6 lg:col-span-2">
                <div class="rounded-2xl border border-stone-200 bg-white p-6">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <h2 class="text-base font-semibold text-stone-900">Lifecycle & Schedule</h2>
                        <div v-if="canUpdate" class="flex items-center gap-2">
                            <label for="event-status-select" class="text-xs font-medium text-stone-600">Status:</label>
                            <select
                                id="event-status-select"
                                :value="event.status"
                                @change="changeStatus"
                                class="min-h-10 rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-sm text-stone-900"
                            >
                                <option v-for="st in statuses" :key="st.value" :value="st.value">
                                    {{ st.label }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs text-stone-500">Venue</dt>
                            <dd class="font-medium text-stone-900">{{ event.venue_name || 'Not specified' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-stone-500">Event Date</dt>
                            <dd class="font-medium text-stone-900">{{ event.event_date || 'Not specified' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-stone-500">Timezone</dt>
                            <dd class="font-medium text-stone-900">{{ event.timezone }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-stone-500">Public Slug</dt>
                            <dd class="font-medium text-stone-900">/e/{{ event.slug }}</dd>
                        </div>
                    </dl>
                </div>

                <div v-if="setting" class="rounded-2xl border border-stone-200 bg-white p-6">
                    <h2 class="text-base font-semibold text-stone-900">Guest & Gallery Policy</h2>
                    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs text-stone-500">Photo Quota per Session</dt>
                            <dd class="font-medium text-stone-900">{{ setting.photo_limit_per_session }} photos</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-stone-500">Gallery Visibility</dt>
                            <dd class="font-medium text-stone-900">{{ setting.gallery_visibility_label }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-stone-500">Guest Downloads</dt>
                            <dd class="font-medium text-stone-900">{{ setting.guest_download_enabled ? 'Enabled' : 'Disabled' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-stone-500">Live Gallery</dt>
                            <dd class="font-medium text-stone-900">{{ setting.live_gallery_enabled ? 'Enabled' : 'Disabled' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-stone-500">Moderation</dt>
                            <dd class="font-medium text-stone-900">{{ setting.moderation_mode_label }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-stone-500">Session Expiry</dt>
                            <dd class="font-medium text-stone-900">{{ setting.session_expiry_minutes }} minutes</dd>
                        </div>
                    </dl>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
