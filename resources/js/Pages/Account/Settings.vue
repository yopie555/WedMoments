<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    profile: { type: Object, required: true },
});

const profileForm = useForm({
    name: props.profile.name,
    email: props.profile.email,
});

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const showCurrent = ref(false);
const showNew = ref(false);

function saveProfile() {
    profileForm.patch('/account/profile', { preserveScroll: true });
}

function savePassword() {
    passwordForm.patch('/account/password', {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
        onError: () => passwordForm.reset('current_password', 'password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head title="Account & Security" />
    <AppLayout>
        <div class="max-w-3xl space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">Account &amp; Security</h1>
                <p class="mt-1 text-sm text-stone-600">
                    Update your login email, display name, and password.
                    <span v-if="profile.is_super_admin" class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">
                        Platform Super Admin
                    </span>
                </p>
            </div>

            <section class="rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-base font-semibold text-stone-950">Profile Details</h2>
                <form @submit.prevent="saveProfile" class="mt-4 space-y-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="acc-name" class="block text-sm font-medium text-stone-800">Full name</label>
                            <input
                                id="acc-name"
                                v-model="profileForm.name"
                                name="name"
                                type="text"
                                autocomplete="name"
                                required
                                class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                            >
                            <p v-if="profileForm.errors.name" role="alert" class="mt-1 text-sm text-rose-700">
                                {{ profileForm.errors.name }}
                            </p>
                        </div>

                        <div>
                            <label for="acc-email" class="block text-sm font-medium text-stone-800">Login email</label>
                            <input
                                id="acc-email"
                                v-model="profileForm.email"
                                name="email"
                                type="email"
                                autocomplete="username"
                                autocapitalize="none"
                                spellcheck="false"
                                required
                                class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                            >
                            <p v-if="profileForm.errors.email" role="alert" class="mt-1 text-sm text-rose-700">
                                {{ profileForm.errors.email }}
                            </p>
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="profileForm.processing"
                        class="min-h-11 rounded-xl bg-stone-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-stone-800 disabled:opacity-60"
                    >
                        {{ profileForm.processing ? 'Saving...' : 'Save Profile' }}
                    </button>
                </form>
            </section>

            <section class="rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-base font-semibold text-stone-950">Change Password</h2>
                <p class="mt-1 text-xs text-stone-500">Use at least 8 characters with a unique password.</p>

                <form @submit.prevent="savePassword" class="mt-4 space-y-4">
                    <div>
                        <div class="flex items-center justify-between">
                            <label for="acc-cur-pw" class="block text-sm font-medium text-stone-800">Current password</label>
                            <button
                                type="button"
                                :aria-pressed="showCurrent"
                                @click="showCurrent = !showCurrent"
                                class="text-xs font-medium text-amber-800 hover:underline"
                            >
                                {{ showCurrent ? 'Hide' : 'Show' }}
                            </button>
                        </div>
                        <input
                            id="acc-cur-pw"
                            v-model="passwordForm.current_password"
                            name="current_password"
                            :type="showCurrent ? 'text' : 'password'"
                            autocomplete="current-password"
                            required
                            class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                        >
                        <p v-if="passwordForm.errors.current_password" role="alert" class="mt-1 text-sm text-rose-700">
                            {{ passwordForm.errors.current_password }}
                        </p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <div class="flex items-center justify-between">
                                <label for="acc-new-pw" class="block text-sm font-medium text-stone-800">New password</label>
                                <button
                                    type="button"
                                    :aria-pressed="showNew"
                                    @click="showNew = !showNew"
                                    class="text-xs font-medium text-amber-800 hover:underline"
                                >
                                    {{ showNew ? 'Hide' : 'Show' }}
                                </button>
                            </div>
                            <input
                                id="acc-new-pw"
                                v-model="passwordForm.password"
                                name="password"
                                :type="showNew ? 'text' : 'password'"
                                autocomplete="new-password"
                                minlength="8"
                                required
                                class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                            >
                            <p v-if="passwordForm.errors.password" role="alert" class="mt-1 text-sm text-rose-700">
                                {{ passwordForm.errors.password }}
                            </p>
                        </div>

                        <div>
                            <label for="acc-conf-pw" class="block text-sm font-medium text-stone-800">Confirm new password</label>
                            <input
                                id="acc-conf-pw"
                                v-model="passwordForm.password_confirmation"
                                name="password_confirmation"
                                :type="showNew ? 'text' : 'password'"
                                autocomplete="new-password"
                                minlength="8"
                                required
                                class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                            >
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="passwordForm.processing"
                        class="min-h-11 rounded-xl bg-amber-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-amber-800 disabled:opacity-60"
                    >
                        {{ passwordForm.processing ? 'Updating...' : 'Update Password' }}
                    </button>
                </form>
            </section>
        </div>
    </AppLayout>
</template>
