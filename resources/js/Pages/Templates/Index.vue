<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    event: { type: Object, required: true },
    templates: { type: Array, default: () => [] },
    canUpdate: { type: Boolean, default: false },
});

const form = useForm({
    name: '',
    description: '',
    headline: props.event.title,
    date_label: props.event.event_date || '',
    primary_color: props.event.branding?.primary_color || '#b45309',
    accent_color: props.event.branding?.accent_color || '#fef3c7',
    typography: 'serif',
    is_published: true,
    is_default: props.templates.length === 0,
    overlay: null,
});

function onOverlayPicked(e) {
    form.overlay = e.target.files?.[0] ?? null;
}

function submit() {
    form.post(`/events/${props.event.id}/templates`, {
        forceFormData: true,
        onSuccess: () => form.reset('name', 'description', 'overlay'),
    });
}

function togglePublish(template) {
    router.patch(`/events/${props.event.id}/templates/${template.id}/publish`, {
        is_published: !template.is_published,
    });
}

function setDefault(template) {
    router.patch(`/events/${props.event.id}/templates/${template.id}/default`);
}

function removeTemplate(template) {
    router.delete(`/events/${props.event.id}/templates/${template.id}`);
}
</script>

<template>
    <Head :title="`Twibbon Studio — ${event.title}`" />
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">Twibbon / Frame Studio</h1>
                <p class="mt-1 text-sm text-stone-600">
                    Upload transparent PNG overlays or generate branded frames for <strong>{{ event.title }}</strong>.
                </p>
            </div>
            <Link :href="`/events/${event.id}`" class="text-sm font-medium text-stone-700 hover:underline">
                Back to event
            </Link>
        </div>

        <div class="mt-8 grid gap-8 lg:grid-cols-5">
            <section v-if="canUpdate" class="rounded-2xl border border-stone-200 bg-white p-6 lg:col-span-2">
                <h2 class="text-base font-semibold text-stone-900">Create Frame Template</h2>
                <form @submit.prevent="submit" class="mt-4 space-y-4">
                    <div>
                        <label for="tpl-name" class="block text-sm font-medium text-stone-800">Template name</label>
                        <input
                            id="tpl-name"
                            v-model="form.name"
                            type="text"
                            required
                            class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 px-3 py-2 text-base"
                        >
                        <p v-if="form.errors.name" role="alert" class="mt-1 text-xs text-rose-700">{{ form.errors.name }}</p>
                    </div>

                    <div>
                        <label for="tpl-overlay" class="block text-sm font-medium text-stone-800">
                            Transparent PNG overlay (optional)
                        </label>
                        <input
                            id="tpl-overlay"
                            type="file"
                            accept="image/png"
                            @change="onOverlayPicked"
                            class="mt-1 block w-full text-sm text-stone-700"
                        >
                        <p class="mt-1 text-xs text-stone-500">
                            Leave empty to auto-generate a framed PNG using the studio settings below.
                        </p>
                        <p v-if="form.errors.overlay" role="alert" class="mt-1 text-xs text-rose-700">{{ form.errors.overlay }}</p>
                    </div>

                    <div>
                        <label for="tpl-headline" class="block text-sm font-medium text-stone-800">Frame headline</label>
                        <input
                            id="tpl-headline"
                            v-model="form.headline"
                            type="text"
                            class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 px-3 py-2 text-base"
                        >
                    </div>

                    <div>
                        <label for="tpl-date" class="block text-sm font-medium text-stone-800">Date / subtitle text</label>
                        <input
                            id="tpl-date"
                            v-model="form.date_label"
                            type="text"
                            class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 px-3 py-2 text-base"
                        >
                    </div>

                    <div class="flex gap-4">
                        <div>
                            <label for="tpl-primary" class="block text-xs font-medium text-stone-700">Primary</label>
                            <input id="tpl-primary" v-model="form.primary_color" type="color" class="mt-1 h-10 w-16 rounded border border-stone-300">
                        </div>
                        <div>
                            <label for="tpl-accent" class="block text-xs font-medium text-stone-700">Accent</label>
                            <input id="tpl-accent" v-model="form.accent_color" type="color" class="mt-1 h-10 w-16 rounded border border-stone-300">
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center gap-2">
                            <input id="tpl-pub" v-model="form.is_published" type="checkbox" class="h-4 w-4 accent-amber-700">
                            <label for="tpl-pub" class="text-sm text-stone-800">Publish to guests immediately</label>
                        </div>
                        <div class="flex items-center gap-2">
                            <input id="tpl-def" v-model="form.is_default" type="checkbox" class="h-4 w-4 accent-amber-700">
                            <label for="tpl-def" class="text-sm text-stone-800">Set as default event frame</label>
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="min-h-11 w-full rounded-xl bg-amber-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-amber-800 disabled:opacity-60"
                    >
                        {{ form.processing ? 'Saving...' : 'Create Template' }}
                    </button>
                </form>
            </section>

            <section class="space-y-4 lg:col-span-3">
                <h2 class="text-base font-semibold text-stone-900">Event Templates ({{ templates.length }})</h2>
                <div v-if="templates.length" class="grid gap-4 sm:grid-cols-2">
                    <article
                        v-for="template in templates"
                        :key="template.id"
                        class="rounded-2xl border border-stone-200 bg-white p-4 space-y-3"
                    >
                        <div class="relative aspect-square overflow-hidden rounded-xl bg-linear-to-br from-stone-200 via-amber-50 to-stone-300">
                            <div class="absolute inset-0 flex items-center justify-center text-xs font-medium text-stone-500">
                                Sample Photo Preview
                            </div>
                            <img :src="template.overlay_url" :alt="`${template.name} overlay`" class="relative h-full w-full object-cover">
                        </div>

                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <h3 class="font-semibold text-stone-900">{{ template.name }}</h3>
                                <p class="text-xs text-stone-500">
                                    {{ template.is_published ? 'Published' : 'Draft' }}
                                    <span v-if="template.is_default"> · Default</span>
                                </p>
                            </div>
                        </div>

                        <div v-if="canUpdate" class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                @click="togglePublish(template)"
                                class="min-h-9 rounded-lg border border-stone-300 px-2.5 py-1 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                            >
                                {{ template.is_published ? 'Unpublish' : 'Publish' }}
                            </button>
                            <button
                                v-if="!template.is_default"
                                type="button"
                                @click="setDefault(template)"
                                class="min-h-9 rounded-lg border border-amber-300 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                            >
                                Set Default
                            </button>
                            <button
                                type="button"
                                @click="removeTemplate(template)"
                                class="min-h-9 rounded-lg border border-rose-200 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50"
                            >
                                Delete
                            </button>
                        </div>
                    </article>
                </div>
                <p v-else class="rounded-2xl border border-dashed border-stone-300 bg-white p-8 text-center text-sm text-stone-500">
                    No templates created yet. Create a studio frame or upload a transparent PNG overlay.
                </p>
            </section>
        </div>
    </AppLayout>
</template>
