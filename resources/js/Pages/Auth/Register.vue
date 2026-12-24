<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const showPassword = ref(false);

const form = useForm({
    name: '',
    workspace_name: '',
    email: '',
    password: '',
    timezone: 'Asia/Jakarta',
});

const timezones = [
    'Asia/Jakarta',
    'Asia/Makassar',
    'Asia/Jayapura',
    'Asia/Singapore',
    'UTC',
];

function submit() {
    form.post('/register', {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Create workspace" />
    <AppLayout>
        <div class="mx-auto max-w-md rounded-2xl border border-stone-200 bg-white p-6 shadow-xs sm:p-8">
            <h1 class="text-2xl font-bold tracking-tight text-stone-950">Create your workspace</h1>
            <p class="mt-1 text-sm text-stone-600">
                Set up your organizer account with a Starter tenant workspace.
            </p>

            <form @submit.prevent="submit" class="mt-6 space-y-4">
                <div>
                    <label for="reg-name" class="block text-sm font-medium text-stone-800">
                        Your name
                    </label>
                    <input
                        id="reg-name"
                        v-model="form.name"
                        name="name"
                        type="text"
                        autocomplete="name"
                        enterkeyhint="next"
                        required
                        :aria-invalid="Boolean(form.errors.name)"
                        :aria-describedby="form.errors.name ? 'reg-name-error' : undefined"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                    <p v-if="form.errors.name" id="reg-name-error" role="alert" class="mt-1 text-sm text-rose-700">
                        {{ form.errors.name }}
                    </p>
                </div>

                <div>
                    <label for="reg-workspace" class="block text-sm font-medium text-stone-800">
                        Studio or organizer name
                    </label>
                    <input
                        id="reg-workspace"
                        v-model="form.workspace_name"
                        name="workspace_name"
                        type="text"
                        autocomplete="organization"
                        enterkeyhint="next"
                        required
                        :aria-invalid="Boolean(form.errors.workspace_name)"
                        :aria-describedby="form.errors.workspace_name ? 'reg-workspace-error' : undefined"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                    <p
                        v-if="form.errors.workspace_name"
                        id="reg-workspace-error"
                        role="alert"
                        class="mt-1 text-sm text-rose-700"
                    >
                        {{ form.errors.workspace_name }}
                    </p>
                </div>

                <div>
                    <label for="reg-email" class="block text-sm font-medium text-stone-800">
                        Email address
                    </label>
                    <input
                        id="reg-email"
                        v-model="form.email"
                        name="email"
                        type="email"
                        autocomplete="username"
                        autocorrect="off"
                        autocapitalize="none"
                        spellcheck="false"
                        enterkeyhint="next"
                        required
                        :aria-invalid="Boolean(form.errors.email)"
                        :aria-describedby="form.errors.email ? 'reg-email-error' : undefined"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                    <p v-if="form.errors.email" id="reg-email-error" role="alert" class="mt-1 text-sm text-rose-700">
                        {{ form.errors.email }}
                    </p>
                </div>

                <div>
                    <div class="flex items-center justify-between">
                        <label for="reg-password" class="block text-sm font-medium text-stone-800">
                            Password
                        </label>
                        <button
                            type="button"
                            :aria-pressed="showPassword"
                            @click="showPassword = !showPassword"
                            class="text-xs font-medium text-amber-800 hover:underline"
                        >
                            {{ showPassword ? 'Hide password' : 'Show password' }}
                        </button>
                    </div>
                    <p id="reg-password-hint" class="mt-0.5 text-xs text-stone-500">
                        Use at least 8 characters.
                    </p>
                    <input
                        id="reg-password"
                        v-model="form.password"
                        name="password"
                        :type="showPassword ? 'text' : 'password'"
                        autocomplete="new-password"
                        minlength="8"
                        enterkeyhint="next"
                        required
                        :aria-invalid="Boolean(form.errors.password)"
                        :aria-describedby="form.errors.password ? 'reg-password-error' : 'reg-password-hint'"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                    <p v-if="form.errors.password" id="reg-password-error" role="alert" class="mt-1 text-sm text-rose-700">
                        {{ form.errors.password }}
                    </p>
                </div>

                <div>
                    <label for="reg-timezone" class="block text-sm font-medium text-stone-800">
                        Default event timezone
                    </label>
                    <select
                        id="reg-timezone"
                        v-model="form.timezone"
                        name="timezone"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                        <option v-for="tz in timezones" :key="tz" :value="tz">
                            {{ tz }}
                        </option>
                    </select>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="min-h-12 w-full rounded-xl bg-amber-700 px-4 py-3 text-base font-semibold text-white hover:bg-amber-800 disabled:opacity-60"
                >
                    {{ form.processing ? 'Creating workspace...' : 'Create workspace' }}
                </button>
            </form>

            <p class="mt-6 text-center text-sm text-stone-600">
                Already have an account?
                <Link href="/login" class="font-semibold text-amber-800 hover:underline">
                    Sign in
                </Link>
            </p>
        </div>
    </AppLayout>
</template>
