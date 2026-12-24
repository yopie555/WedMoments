<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const showPassword = ref(false);

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit() {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Sign in" />
    <AppLayout>
        <div class="mx-auto max-w-md rounded-2xl border border-stone-200 bg-white p-6 shadow-xs sm:p-8">
            <h1 class="text-2xl font-bold tracking-tight text-stone-950">Sign in to WedMoments</h1>
            <p class="mt-1 text-sm text-stone-600">Manage your event workspaces, templates, and galleries.</p>

            <form @submit.prevent="submit" class="mt-6 space-y-5">
                <div>
                    <label for="login-email" class="block text-sm font-medium text-stone-800">
                        Email address
                    </label>
                    <input
                        id="login-email"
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
                        :aria-describedby="form.errors.email ? 'login-email-error' : undefined"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                    <p
                        v-if="form.errors.email"
                        id="login-email-error"
                        role="alert"
                        class="mt-1.5 text-sm text-rose-700"
                    >
                        {{ form.errors.email }}
                    </p>
                </div>

                <div>
                    <div class="flex items-center justify-between">
                        <label for="login-password" class="block text-sm font-medium text-stone-800">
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
                    <input
                        id="login-password"
                        v-model="form.password"
                        name="password"
                        :type="showPassword ? 'text' : 'password'"
                        autocomplete="current-password"
                        enterkeyhint="done"
                        required
                        :aria-invalid="Boolean(form.errors.password)"
                        :aria-describedby="form.errors.password ? 'login-password-error' : undefined"
                        class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                    >
                    <p
                        v-if="form.errors.password"
                        id="login-password-error"
                        role="alert"
                        class="mt-1.5 text-sm text-rose-700"
                    >
                        {{ form.errors.password }}
                    </p>
                </div>

                <div class="flex items-center gap-2.5">
                    <input
                        id="login-remember"
                        v-model="form.remember"
                        name="remember"
                        type="checkbox"
                        class="h-4 w-4 rounded border-stone-400 accent-amber-700"
                    >
                    <label for="login-remember" class="text-sm text-stone-700">
                        Keep me signed in on this device
                    </label>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="min-h-12 w-full rounded-xl bg-amber-700 px-4 py-3 text-base font-semibold text-white hover:bg-amber-800 disabled:opacity-60"
                >
                    {{ form.processing ? 'Signing in...' : 'Sign in' }}
                </button>
            </form>

            <p class="mt-6 text-center text-sm text-stone-600">
                New organizer?
                <Link href="/register" class="font-semibold text-amber-800 hover:underline">
                    Create a workspace
                </Link>
            </p>
        </div>
    </AppLayout>
</template>
