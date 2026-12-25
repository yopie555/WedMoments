<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import EventFormFields from '../../Components/EventFormFields.vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    event: { type: Object, required: true },
    options: { type: Object, required: true },
});

const form = useForm({
    title: props.event.title,
    slug: props.event.slug,
    subtitle: props.event.subtitle,
    description: props.event.description,
    venue_name: props.event.venue_name,
    city: props.event.city ?? '',
    event_date: props.event.event_date,
    timezone: props.event.timezone,
    status: props.event.status,
    primary_color: props.event.primary_color,
    accent_color: props.event.accent_color,
    welcome_message: props.event.welcome_message,
    photo_limit_per_session: props.event.photo_limit_per_session,
    session_expiry_minutes: props.event.session_expiry_minutes,
    gallery_visibility: props.event.gallery_visibility,
    guest_download_enabled: props.event.guest_download_enabled,
    live_gallery_enabled: props.event.live_gallery_enabled,
    show_guest_name: props.event.show_guest_name,
    show_capture_time: props.event.show_capture_time,
    moderation_mode: props.event.moderation_mode,
    require_frame: props.event.require_frame,
    require_consent: props.event.require_consent,
    consent_text: props.event.consent_text,
    access_pin: '',
    clear_access_pin: false,
    retention_days: props.event.retention_days ?? '',
});

function submit() {
    form.patch(`/events/${props.event.id}`);
}
</script>

<template>
    <Head :title="`Edit ${event.title}`" />
    <AppLayout>
        <div class="max-w-3xl">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-stone-950">Edit Event Settings</h1>
                    <p class="mt-1 text-sm text-stone-600">{{ event.title }}</p>
                </div>
                <Link :href="`/events/${event.id}`" class="text-sm font-medium text-stone-600 hover:underline">
                    Back to event
                </Link>
            </div>

            <form @submit.prevent="submit" class="mt-6 space-y-6">
                <EventFormFields
                    :form="form"
                    :options="options"
                    is-edit
                    :has-access-pin="event.has_access_pin"
                />

                <div class="flex items-center gap-3">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="min-h-12 rounded-xl bg-amber-700 px-6 py-3 text-base font-semibold text-white hover:bg-amber-800 disabled:opacity-60"
                    >
                        {{ form.processing ? 'Saving...' : 'Save Event Settings' }}
                    </button>
                    <Link
                        :href="`/events/${event.id}`"
                        class="min-h-12 inline-flex items-center rounded-xl border border-stone-300 bg-white px-5 py-3 text-sm font-semibold text-stone-700 hover:bg-stone-100"
                    >
                        Cancel
                    </Link>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
