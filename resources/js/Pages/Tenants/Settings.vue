<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    tenant: { type: Object, required: true },
    watermark: { type: Object, default: () => ({ has_image: false, image_url: null, enabled: false, position: 'bottom-right', opacity: 75, scale: 18, tagline: '' }) },
    subscription: { type: Object, default: null },
    members: { type: Array, default: () => [] },
    canUpdate: { type: Boolean, default: false },
    timezones: { type: Array, default: () => [] },
});

const form = useForm({
    name: props.tenant.name,
    city: props.tenant.city ?? '',
    default_timezone: props.tenant.default_timezone,
});

const watermarkForm = useForm({
    watermark: null,
    enabled: Boolean(props.watermark?.enabled ?? false),
    position: props.watermark?.position ?? 'bottom-right',
    opacity: Number(props.watermark?.opacity ?? 75),
    scale: Number(props.watermark?.scale ?? 18),
    tagline: props.watermark?.tagline ?? '',
});

function saveWatermark() {
    watermarkForm.post(`/tenants/${props.tenant.id}/watermark`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => watermarkForm.reset('watermark'),
    });
}

function removeWatermark() {
    router.delete(`/tenants/${props.tenant.id}/watermark`, { preserveScroll: true });
}

const staffForm = useForm({
    name: '',
    email: '',
});

function submit() {
    form.patch(`/tenants/${props.tenant.id}/settings`);
}

function addStaff() {
    staffForm.post(`/tenants/${props.tenant.id}/members`, {
        preserveScroll: true,
        onSuccess: () => staffForm.reset(),
    });
}

function removeMember(member) {
    router.delete(`/tenants/${props.tenant.id}/members/${member.id}`, { preserveScroll: true });
}
</script>

<template>
    <Head :title="`${tenant.name} Settings`" />
    <AppLayout>
        <div class="max-w-3xl space-y-8">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-stone-950">Workspace Settings</h1>
                    <p class="mt-1 text-sm text-stone-600">
                        Manage tenant defaults for <span class="font-medium text-stone-800">{{ tenant.slug }}</span>.
                    </p>
                </div>
                <Link
                    v-if="canUpdate"
                    :href="`/tenants/${tenant.id}/billing`"
                    class="min-h-11 inline-flex items-center rounded-xl border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-800 hover:bg-stone-100"
                >
                    Plans & Billing ({{ subscription?.plan_code ?? 'starter' }})
                </Link>
            </div>

            <section class="rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-base font-semibold text-stone-900">General Configuration</h2>

                <form @submit.prevent="submit" class="mt-4 space-y-4">
                    <div>
                        <label for="tenant-name" class="block text-sm font-medium text-stone-800">
                            Workspace name
                        </label>
                        <input
                            id="tenant-name"
                            v-model="form.name"
                            name="name"
                            type="text"
                            :disabled="!canUpdate"
                            required
                            :aria-invalid="Boolean(form.errors.name)"
                            :aria-describedby="form.errors.name ? 'tenant-name-error' : undefined"
                            class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900 disabled:bg-stone-100"
                        >
                        <p v-if="form.errors.name" id="tenant-name-error" role="alert" class="mt-1 text-sm text-rose-700">
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <div>
                        <label for="tenant-city" class="block text-sm font-medium text-stone-800">
                            City (Kota)
                        </label>
                        <input
                            id="tenant-city"
                            v-model="form.city"
                            name="city"
                            type="text"
                            :disabled="!canUpdate"
                            placeholder="e.g. Jakarta, Bandung, Surabaya"
                            class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900 disabled:bg-stone-100"
                        >
                    </div>

                    <div>
                        <label for="tenant-timezone" class="block text-sm font-medium text-stone-800">
                            Default timezone
                        </label>
                        <select
                            id="tenant-timezone"
                            v-model="form.default_timezone"
                            name="default_timezone"
                            :disabled="!canUpdate"
                            class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900 disabled:bg-stone-100"
                        >
                            <option v-for="tz in timezones" :key="tz" :value="tz">
                                {{ tz }}
                            </option>
                        </select>
                    </div>

                    <button
                        v-if="canUpdate"
                        type="submit"
                        :disabled="form.processing"
                        class="min-h-11 rounded-xl bg-amber-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-amber-800 disabled:opacity-60"
                    >
                        {{ form.processing ? 'Saving...' : 'Save changes' }}
                    </button>
                </form>
            </section>

            <section class="rounded-2xl border border-stone-200 bg-white p-6 space-y-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-stone-900">WO Marketing Watermark</h2>
                        <p class="mt-0.5 text-xs text-stone-500">
                            Upload your Wedding Organizer transparent PNG logo to automatically brand guest photos and reserve a slot in Twibbon frames.
                        </p>
                    </div>
                    <button
                        v-if="canUpdate && watermark.has_image"
                        type="button"
                        @click="removeWatermark"
                        class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50"
                    >
                        Remove Watermark
                    </button>
                </div>

                <div class="grid gap-5 md:grid-cols-2 items-start">
                    <form v-if="canUpdate" @submit.prevent="saveWatermark" class="space-y-4">
                        <div>
                            <label for="wm-file" class="block text-xs font-medium text-stone-700">
                                Watermark Logo (PNG / WebP recommended)
                            </label>
                            <input
                                id="wm-file"
                                type="file"
                                accept="image/png,image/webp,image/jpeg"
                                @change="watermarkForm.watermark = $event.target.files?.[0] ?? null"
                                class="mt-1 block w-full text-xs text-stone-700"
                            >
                            <p v-if="watermarkForm.errors.watermark" role="alert" class="mt-1 text-xs text-rose-700">
                                {{ watermarkForm.errors.watermark }}
                            </p>
                        </div>

                        <div class="flex items-center gap-2">
                            <input id="wm-enabled" v-model="watermarkForm.enabled" type="checkbox" class="h-4 w-4 accent-amber-700">
                            <label for="wm-enabled" class="text-sm font-medium text-stone-800">
                                Auto-apply watermark to guest photos
                            </label>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label for="wm-pos" class="block text-xs font-medium text-stone-700">Position</label>
                                <select id="wm-pos" v-model="watermarkForm.position" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-2.5 text-sm">
                                    <option value="bottom-right">Bottom Right</option>
                                    <option value="bottom-left">Bottom Left</option>
                                    <option value="bottom-center">Bottom Center</option>
                                    <option value="top-right">Top Right</option>
                                    <option value="top-left">Top Left</option>
                                </select>
                            </div>
                            <div>
                                <label for="wm-tagline" class="block text-xs font-medium text-stone-700">Marketing Tagline (optional)</label>
                                <input
                                    id="wm-tagline"
                                    v-model="watermarkForm.tagline"
                                    type="text"
                                    maxlength="80"
                                    placeholder="@magnolia.wo"
                                    class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-3 text-sm"
                                >
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label for="wm-scale" class="flex justify-between text-xs font-medium text-stone-700">
                                    <span>Size</span><span>{{ watermarkForm.scale }}%</span>
                                </label>
                                <input id="wm-scale" v-model.number="watermarkForm.scale" type="range" min="8" max="35" class="mt-1 w-full accent-amber-700">
                            </div>
                            <div>
                                <label for="wm-opacity" class="flex justify-between text-xs font-medium text-stone-700">
                                    <span>Opacity</span><span>{{ watermarkForm.opacity }}%</span>
                                </label>
                                <input id="wm-opacity" v-model.number="watermarkForm.opacity" type="range" min="15" max="100" class="mt-1 w-full accent-amber-700">
                            </div>
                        </div>

                        <button
                            type="submit"
                            :disabled="watermarkForm.processing"
                            class="min-h-11 rounded-xl bg-stone-900 px-5 py-2 text-sm font-semibold text-white hover:bg-stone-800 disabled:opacity-60"
                        >
                            {{ watermarkForm.processing ? 'Saving...' : 'Save Watermark Settings' }}
                        </button>
                    </form>

                    <!-- Live Placement Preview -->
                    <div class="rounded-2xl border border-stone-200 bg-stone-900 p-4 text-white">
                        <p class="mb-2 text-[11px] font-medium text-stone-300">Watermark Placement Preview</p>
                        <div class="relative aspect-4/3 w-full overflow-hidden rounded-xl bg-linear-to-br from-stone-700 via-stone-800 to-stone-900 flex items-center justify-center">
                            <span class="text-xs text-stone-400">Sample Guest Photo</span>

                            <div
                                v-if="watermark.has_image || watermarkForm.tagline"
                                class="absolute flex flex-col items-center gap-0.5 rounded-lg bg-black/25 px-2 py-1 backdrop-blur-xs"
                                :style="{ opacity: watermarkForm.opacity / 100 }"
                                :class="{
                                    'bottom-2.5 right-2.5': watermarkForm.position === 'bottom-right',
                                    'bottom-2.5 left-2.5': watermarkForm.position === 'bottom-left',
                                    'top-2.5 right-2.5': watermarkForm.position === 'top-right',
                                    'top-2.5 left-2.5': watermarkForm.position === 'top-left',
                                    'bottom-2.5 left-1/2 -translate-x-1/2': watermarkForm.position === 'bottom-center',
                                }"
                            >
                                <img
                                    v-if="watermark.image_url"
                                    :src="watermark.image_url"
                                    alt="WO Watermark"
                                    class="max-h-12 max-w-28 object-contain"
                                >
                                <span v-if="watermarkForm.tagline" class="text-[10px] font-semibold tracking-wide text-white">
                                    {{ watermarkForm.tagline }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="rounded-2xl border border-stone-200 bg-white p-6 space-y-5">
                <h2 class="text-base font-semibold text-stone-900">Workspace Members</h2>

                <form v-if="canUpdate" @submit.prevent="addStaff" class="grid gap-3 rounded-xl border border-stone-200 bg-stone-50 p-4 sm:grid-cols-3">
                    <div>
                        <label for="staff-name" class="block text-xs font-medium text-stone-700">Staff name</label>
                        <input id="staff-name" v-model="staffForm.name" type="text" required class="mt-1 min-h-10 w-full rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-sm">
                    </div>
                    <div>
                        <label for="staff-email" class="block text-xs font-medium text-stone-700">Staff email</label>
                        <input id="staff-email" v-model="staffForm.email" type="email" required class="mt-1 min-h-10 w-full rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-sm">
                    </div>
                    <div class="flex items-end">
                        <button type="submit" :disabled="staffForm.processing" class="min-h-10 w-full rounded-lg bg-stone-900 px-4 py-1.5 text-xs font-semibold text-white hover:bg-stone-800">
                            Add Event Staff
                        </button>
                    </div>
                </form>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <caption class="visually-hidden">Members authorized in this workspace</caption>
                        <thead>
                            <tr class="border-b border-stone-200 text-xs uppercase tracking-wider text-stone-500">
                                <th scope="col" class="py-2 pr-4">Name</th>
                                <th scope="col" class="py-2 pr-4">Email</th>
                                <th scope="col" class="py-2 pr-4">Role</th>
                                <th scope="col" class="py-2">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="member in members" :key="member.id">
                                <td class="py-3 pr-4 font-medium text-stone-900">{{ member.name }}</td>
                                <td class="py-3 pr-4 text-stone-600">{{ member.email }}</td>
                                <td class="py-3 pr-4 text-stone-700">{{ member.role_label }}</td>
                                <td class="py-3">
                                    <button
                                        v-if="canUpdate && member.role !== 'tenant_admin'"
                                        type="button"
                                        @click="removeMember(member)"
                                        class="text-xs font-semibold text-rose-700 hover:underline"
                                    >
                                        Remove
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
