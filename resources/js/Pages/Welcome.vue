<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../Layouts/AppLayout.vue';

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
</script>

<template>
    <Head title="Every Moment Deserves to Be Remembered" />
    <AppLayout>
        <section class="mx-auto max-w-3xl py-8 text-center sm:py-14">
            <p class="inline-flex items-center rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold uppercase tracking-wider text-amber-900">
                Multi-Tenant Event Photo Platform
            </p>
            <h1 class="mt-4 text-3xl font-bold tracking-tight text-stone-950 sm:text-5xl">
                Every Moment Deserves to Be Remembered.
            </h1>
            <p class="mt-4 text-base leading-relaxed text-stone-600 sm:text-lg">
                Collect guest photos via event QR codes with automatic session quota enforcement, custom twibbon frames,
                hourly timeline organization, and live event galleries.
            </p>

            <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                <Link
                    v-if="user"
                    href="/dashboard"
                    class="min-h-12 inline-flex items-center rounded-xl bg-amber-700 px-6 py-3 text-base font-semibold text-white hover:bg-amber-800"
                >
                    Open Dashboard
                </Link>
                <template v-else>
                    <Link
                        href="/register"
                        class="min-h-12 inline-flex items-center rounded-xl bg-amber-700 px-6 py-3 text-base font-semibold text-white hover:bg-amber-800"
                    >
                        Start your workspace
                    </Link>
                    <Link
                        href="/login"
                        class="min-h-12 inline-flex items-center rounded-xl border border-stone-300 bg-white px-6 py-3 text-base font-semibold text-stone-800 hover:bg-stone-100"
                    >
                        Sign in
                    </Link>
                </template>
            </div>
        </section>

        <section class="mt-8 grid gap-4 sm:grid-cols-3">
            <article class="rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-base font-semibold text-stone-900">Tenant Isolation</h2>
                <p class="mt-2 text-sm leading-relaxed text-stone-600">
                    Each studio or organizer manages isolated events, staff roles, templates, and subscription limits.
                </p>
            </article>
            <article class="rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-base font-semibold text-stone-900">Authoritative 10-Photo Quota</h2>
                <p class="mt-2 text-sm leading-relaxed text-stone-600">
                    QR re-scans resume the guest session cleanly while enforcing server-side atomic upload limits.
                </p>
            </article>
            <article class="rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-base font-semibold text-stone-900">Live Public Gallery</h2>
                <p class="mt-2 text-sm leading-relaxed text-stone-600">
                    Guests browse and download approved moments without consuming their personal upload allowance.
                </p>
            </article>
        </section>
    </AppLayout>
</template>
