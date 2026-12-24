<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../Layouts/AppLayout.vue';

const props = defineProps({
    subscription: { type: Object, default: null },
    activeEventsCount: { type: Number, default: 0 },
    eventCredits: { type: Number, default: 0 },
    recentEvents: { type: Array, default: () => [] },
    memberCount: { type: Number, default: 0 },
    recentAuditLogs: { type: Array, default: () => [] },
});

const page = usePage();
const activeTenant = computed(() => page.props.activeTenant ?? null);
</script>

<template>
    <Head title="Dashboard" />
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">
                    {{ activeTenant ? activeTenant.name : 'Platform Overview' }}
                </h1>
                <p class="mt-1 text-sm text-stone-600">
                    Manage your wedding and event photo booths, QR codes, and gallery policies.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <Link
                    v-if="activeTenant"
                    href="/events/create"
                    class="min-h-11 inline-flex items-center rounded-xl bg-amber-700 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-800"
                >
                    New Event
                </Link>
                <Link
                    v-if="activeTenant"
                    :href="`/tenants/${activeTenant.id}/settings`"
                    class="min-h-11 inline-flex items-center rounded-xl border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-800 hover:bg-stone-100"
                >
                    Workspace Settings
                </Link>
            </div>
        </div>

        <section class="mt-6 grid gap-4 sm:grid-cols-3">
            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Plan</p>
                <p class="mt-2 text-2xl font-bold capitalize text-stone-950">
                    {{ subscription?.plan_code ?? 'None' }}
                </p>
                <p class="mt-1 text-xs text-stone-600">
                    Default session quota: {{ subscription?.default_photo_limit_per_session ?? 10 }} photos
                </p>
            </article>

            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Event Credits</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">
                    {{ eventCredits }}
                </p>
                <p class="mt-1 text-xs text-stone-600">
                    {{ activeEventsCount }} active event(s) ·
                    <Link v-if="activeTenant" :href="`/tenants/${activeTenant.id}/billing`" class="font-medium text-amber-800 hover:underline">
                        Credits &amp; usage
                    </Link>
                </p>
            </article>

            <article class="rounded-2xl border border-stone-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Team Members</p>
                <p class="mt-2 text-2xl font-bold text-stone-950">
                    {{ memberCount }}
                </p>
                <p class="mt-1 text-xs text-stone-600">
                    Timezone: {{ activeTenant?.default_timezone ?? 'Asia/Jakarta' }}
                </p>
            </article>
        </section>

        <section class="mt-8 grid gap-6 lg:grid-cols-2">
            <div class="rounded-2xl border border-stone-200 bg-white p-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-stone-900">Recent Events</h2>
                    <Link href="/events" class="text-xs font-semibold text-amber-800 hover:underline">
                        Manage all
                    </Link>
                </div>
                <ul v-if="recentEvents.length" class="mt-4 divide-y divide-stone-100 text-sm">
                    <li v-for="item in recentEvents" :key="item.id" class="flex items-center justify-between py-2.5">
                        <div>
                            <Link :href="`/events/${item.id}`" class="font-medium text-stone-900 hover:underline">
                                {{ item.title }}
                            </Link>
                            <p class="text-xs text-stone-500">
                                {{ item.event_date || 'Date TBD' }} · {{ item.timezone }}
                            </p>
                        </div>
                        <span class="rounded-full bg-stone-100 px-2.5 py-1 text-xs font-medium text-stone-700">
                            {{ item.status_label }}
                        </span>
                    </li>
                </ul>
                <p v-else class="mt-3 text-sm text-stone-500">
                    No events yet. Create your first event to generate a guest QR code.
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-base font-semibold text-stone-900">Recent Workspace Activity</h2>
                <ul v-if="recentAuditLogs.length" class="mt-4 divide-y divide-stone-100 text-sm">
                    <li v-for="entry in recentAuditLogs" :key="entry.id" class="flex items-center justify-between py-2.5">
                        <span class="font-medium text-stone-800">{{ entry.action }}</span>
                        <span class="text-xs text-stone-500">{{ entry.created_at }}</span>
                    </li>
                </ul>
                <p v-else class="mt-3 text-sm text-stone-500">
                    No workspace audit entries recorded yet.
                </p>
            </div>
        </section>
    </AppLayout>
</template>
