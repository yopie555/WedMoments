<script setup>
defineProps({
    form: { type: Object, required: true },
    options: { type: Object, required: true },
    isEdit: { type: Boolean, default: false },
    hasAccessPin: { type: Boolean, default: false },
});
</script>

<template>
    <div class="space-y-8">
        <fieldset class="rounded-2xl border border-stone-200 bg-white p-6 space-y-4">
            <legend class="px-2 text-base font-semibold text-stone-900">Event Details</legend>

            <div>
                <label for="ev-title" class="block text-sm font-medium text-stone-800">Event title</label>
                <input
                    id="ev-title"
                    v-model="form.title"
                    name="title"
                    type="text"
                    required
                    :aria-invalid="Boolean(form.errors.title)"
                    :aria-describedby="form.errors.title ? 'ev-title-error' : undefined"
                    class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                >
                <p v-if="form.errors.title" id="ev-title-error" role="alert" class="mt-1 text-sm text-rose-700">
                    {{ form.errors.title }}
                </p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="ev-slug" class="block text-sm font-medium text-stone-800">
                        Public URL slug (optional)
                    </label>
                    <input
                        id="ev-slug"
                        v-model="form.slug"
                        name="slug"
                        type="text"
                        autocorrect="off"
                        autocapitalize="none"
                        spellcheck="false"
                        :aria-invalid="Boolean(form.errors.slug)"
                        :aria-describedby="form.errors.slug ? 'ev-slug-error' : 'ev-slug-hint'"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                    <p id="ev-slug-hint" class="mt-1 text-xs text-stone-500">
                        Letters, numbers, and dashes only. Auto-generated if empty.
                    </p>
                    <p v-if="form.errors.slug" id="ev-slug-error" role="alert" class="mt-1 text-sm text-rose-700">
                        {{ form.errors.slug }}
                    </p>
                </div>

                <div>
                    <label for="ev-subtitle" class="block text-sm font-medium text-stone-800">
                        Subtitle / Couple names
                    </label>
                    <input
                        id="ev-subtitle"
                        v-model="form.subtitle"
                        name="subtitle"
                        type="text"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label for="ev-venue" class="block text-sm font-medium text-stone-800">Venue</label>
                    <input
                        id="ev-venue"
                        v-model="form.venue_name"
                        name="venue_name"
                        type="text"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                </div>

                <div>
                    <label for="ev-city" class="block text-sm font-medium text-stone-800">City (Kota)</label>
                    <input
                        id="ev-city"
                        v-model="form.city"
                        name="city"
                        type="text"
                        placeholder="e.g. Jakarta"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                </div>

                <div>
                    <label for="ev-date" class="block text-sm font-medium text-stone-800">Event date</label>
                    <input
                        id="ev-date"
                        v-model="form.event_date"
                        name="event_date"
                        type="date"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                </div>

                <div>
                    <label for="ev-timezone" class="block text-sm font-medium text-stone-800">Event timezone</label>
                    <select
                        id="ev-timezone"
                        v-model="form.timezone"
                        name="timezone"
                        required
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                        <option v-for="tz in options.timezones" :key="tz" :value="tz">{{ tz }}</option>
                    </select>
                </div>
            </div>

            <div>
                <label for="ev-status" class="block text-sm font-medium text-stone-800">Lifecycle status</label>
                <select
                    id="ev-status"
                    v-model="form.status"
                    name="status"
                    required
                    :aria-invalid="Boolean(form.errors.status)"
                    :aria-describedby="form.errors.status ? 'ev-status-error' : undefined"
                    class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                >
                    <option v-for="st in options.statuses" :key="st.value" :value="st.value">
                        {{ st.label }}
                    </option>
                </select>
                <p v-if="form.errors.status" id="ev-status-error" role="alert" class="mt-1 text-sm text-rose-700">
                    {{ form.errors.status }}
                </p>
            </div>
        </fieldset>

        <fieldset class="rounded-2xl border border-stone-200 bg-white p-6 space-y-4">
            <legend class="px-2 text-base font-semibold text-stone-900">Branding</legend>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="ev-primary-color" class="block text-sm font-medium text-stone-800">Primary color</label>
                    <input
                        id="ev-primary-color"
                        v-model="form.primary_color"
                        name="primary_color"
                        type="color"
                        class="mt-1.5 h-12 w-24 cursor-pointer rounded-xl border border-stone-300 bg-white p-1"
                    >
                </div>

                <div>
                    <label for="ev-accent-color" class="block text-sm font-medium text-stone-800">Accent color</label>
                    <input
                        id="ev-accent-color"
                        v-model="form.accent_color"
                        name="accent_color"
                        type="color"
                        class="mt-1.5 h-12 w-24 cursor-pointer rounded-xl border border-stone-300 bg-white p-1"
                    >
                </div>
            </div>

            <div>
                <label for="ev-welcome" class="block text-sm font-medium text-stone-800">Guest welcome message</label>
                <textarea
                    id="ev-welcome"
                    v-model="form.welcome_message"
                    name="welcome_message"
                    rows="2"
                    class="mt-1.5 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                ></textarea>
            </div>
        </fieldset>

        <fieldset class="rounded-2xl border border-stone-200 bg-white p-6 space-y-5">
            <legend class="px-2 text-base font-semibold text-stone-900">Guest Upload & Gallery Settings</legend>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="ev-photo-limit" class="block text-sm font-medium text-stone-800">
                        Max photos per guest session
                    </label>
                    <input
                        id="ev-photo-limit"
                        v-model.number="form.photo_limit_per_session"
                        name="photo_limit_per_session"
                        type="number"
                        min="1"
                        max="100"
                        required
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                    <p class="mt-1 text-xs text-stone-500">Default is 10 photos per session, enforced on server.</p>
                </div>

                <div>
                    <label for="ev-expiry" class="block text-sm font-medium text-stone-800">
                        Guest session expiry (minutes)
                    </label>
                    <input
                        id="ev-expiry"
                        v-model.number="form.session_expiry_minutes"
                        name="session_expiry_minutes"
                        type="number"
                        min="30"
                        max="10080"
                        required
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                </div>

                <div>
                    <label for="ev-retention" class="block text-sm font-medium text-stone-800">
                        Photo auto-cleanup (days)
                    </label>
                    <input
                        id="ev-retention"
                        v-model="form.retention_days"
                        name="retention_days"
                        type="number"
                        min="1"
                        max="3650"
                        placeholder="e.g. 90 (optional)"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                    <p class="mt-1 text-xs text-stone-500">Auto-delete photos after event ends. Leave blank to keep.</p>
                </div>
            </div>

            <fieldset class="space-y-2">
                <legend class="text-sm font-medium text-stone-800">Gallery visibility</legend>
                <div class="space-y-2 pt-1">
                    <div v-for="vis in options.visibilities" :key="vis.value" class="flex items-center gap-2.5">
                        <input
                            :id="`vis-${vis.value}`"
                            v-model="form.gallery_visibility"
                            type="radio"
                            name="gallery_visibility"
                            :value="vis.value"
                            class="h-4 w-4 accent-amber-700"
                        >
                        <label :for="`vis-${vis.value}`" class="text-sm text-stone-700">{{ vis.label }}</label>
                    </div>
                </div>
            </fieldset>

            <fieldset class="space-y-2">
                <legend class="text-sm font-medium text-stone-800">Moderation mode</legend>
                <div class="space-y-2 pt-1">
                    <div v-for="mod in options.moderationModes" :key="mod.value" class="flex items-center gap-2.5">
                        <input
                            :id="`mod-${mod.value}`"
                            v-model="form.moderation_mode"
                            type="radio"
                            name="moderation_mode"
                            :value="mod.value"
                            class="h-4 w-4 accent-amber-700"
                        >
                        <label :for="`mod-${mod.value}`" class="text-sm text-stone-700">{{ mod.label }}</label>
                    </div>
                </div>
            </fieldset>

            <div class="grid gap-3 sm:grid-cols-2">
                <div class="flex items-center gap-2.5">
                    <input
                        id="ev-download"
                        v-model="form.guest_download_enabled"
                        type="checkbox"
                        class="h-4 w-4 accent-amber-700"
                    >
                    <label for="ev-download" class="text-sm text-stone-800">Allow guests to download gallery photos</label>
                </div>

                <div class="flex items-center gap-2.5">
                    <input
                        id="ev-live"
                        v-model="form.live_gallery_enabled"
                        type="checkbox"
                        class="h-4 w-4 accent-amber-700"
                    >
                    <label for="ev-live" class="text-sm text-stone-800">Enable Live Gallery auto-updates</label>
                </div>

                <div class="flex items-center gap-2.5">
                    <input
                        id="ev-show-name"
                        v-model="form.show_guest_name"
                        type="checkbox"
                        class="h-4 w-4 accent-amber-700"
                    >
                    <label for="ev-show-name" class="text-sm text-stone-800">Show uploader name in gallery</label>
                </div>

                <div class="flex items-center gap-2.5">
                    <input
                        id="ev-show-time"
                        v-model="form.show_capture_time"
                        type="checkbox"
                        class="h-4 w-4 accent-amber-700"
                    >
                    <label for="ev-show-time" class="text-sm text-stone-800">Show capture time in gallery</label>
                </div>

                <div class="flex items-center gap-2.5">
                    <input
                        id="ev-require-frame"
                        v-model="form.require_frame"
                        type="checkbox"
                        class="h-4 w-4 accent-amber-700"
                    >
                    <label for="ev-require-frame" class="text-sm text-stone-800">Require twibbon frame before upload</label>
                </div>

                <div class="flex items-center gap-2.5">
                    <input
                        id="ev-require-consent"
                        v-model="form.require_consent"
                        type="checkbox"
                        class="h-4 w-4 accent-amber-700"
                    >
                    <label for="ev-require-consent" class="text-sm text-stone-800">Require guest privacy consent</label>
                </div>
            </div>

            <div>
                <label for="ev-pin" class="block text-sm font-medium text-stone-800">
                    Optional event PIN (4–12 characters)
                </label>
                <input
                    id="ev-pin"
                    v-model="form.access_pin"
                    name="access_pin"
                    type="password"
                    autocomplete="off"
                    class="mt-1.5 min-h-12 w-full max-w-xs rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                >
                <p v-if="isEdit && hasAccessPin" class="mt-1 text-xs text-stone-600">
                    A PIN is currently configured. Leave blank to keep it.
                </p>
                <div v-if="isEdit && hasAccessPin" class="mt-2 flex items-center gap-2">
                    <input id="ev-clear-pin" v-model="form.clear_access_pin" type="checkbox" class="h-4 w-4 accent-amber-700">
                    <label for="ev-clear-pin" class="text-xs text-stone-700">Remove existing event PIN</label>
                </div>
            </div>
        </fieldset>
    </div>
</template>
