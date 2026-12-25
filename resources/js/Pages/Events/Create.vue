<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import EventFormFields from '../../Components/EventFormFields.vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    eventCredits: { type: Number, default: 0 },
    defaults: { type: Object, required: true },
    options: { type: Object, required: true },
});

const form = useForm({
    title: '',
    slug: '',
    subtitle: '',
    description: '',
    venue_name: '',
    city: props.defaults.city ?? '',
    event_date: '',
    timezone: props.defaults.timezone,
    status: props.defaults.status,
    primary_color: '#b45309',
    accent_color: '#fef3c7',
    welcome_message: 'Share your favorite moments with us.',
    photo_limit_per_session: props.defaults.photo_limit_per_session,
    session_expiry_minutes: props.defaults.session_expiry_minutes,
    gallery_visibility: props.defaults.gallery_visibility,
    guest_download_enabled: props.defaults.guest_download_enabled,
    live_gallery_enabled: props.defaults.live_gallery_enabled,
    show_guest_name: props.defaults.show_guest_name,
    show_capture_time: props.defaults.show_capture_time,
    moderation_mode: props.defaults.moderation_mode,
    require_frame: props.defaults.require_frame,
    require_consent: props.defaults.require_consent,
    consent_text: '',
    access_pin: '',
    retention_days: props.defaults.retention_days ?? '',
});

function submit() {
    form.post('/events');
}
</script>

<template>
    <Head title="Create Event" />
    <AppLayout>
        <div class="max-w-3xl">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-stone-950">Create Event</h1>
                    <p class="mt-1 text-sm text-stone-600">
                        Configure event branding, timezone, and guest upload defaults.
                    </p>
                </div>
                <Link href="/events" class="text-sm font-medium text-stone-600 hover:underline">
                    Back to events
                </Link>
            </div>

            <div
                class="mt-4 rounded-2xl border px-4 py-3 text-sm"
                :class="eventCredits > 0 ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-200 bg-amber-50 text-amber-900'"
            >
                <span class="font-semibold">Event Credits available: {{ eventCredits }}.</span>
                <span v-if="eventCredits > 0">
                    Creating an Active event uses 1 credit. Saving as Draft is free until you activate it.
                </span>
                <span v-else>
                    You have 0 credits — you can still create this event as <strong>Draft</strong> to design Twibbon frames, then top up 1 credit via the WedMoments owner to activate it.
                </span>
            </div>

            <form @submit.prevent="submit" class="mt-6 space-y-6">
                <EventFormFields :form="form" :options="options" />

                <div class="flex items-center gap-3">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="min-h-12 rounded-xl bg-amber-700 px-6 py-3 text-base font-semibold text-white hover:bg-amber-800 disabled:opacity-60"
                    >
                        {{ form.processing ? 'Creating...' : 'Create Event & Generate QR' }}
                    </button>
                    <Link
                        href="/events"
                        class="min-h-12 inline-flex items-center rounded-xl border border-stone-300 bg-white px-5 py-3 text-sm font-semibold text-stone-700 hover:bg-stone-100"
                    >
                        Cancel
                    </Link>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
