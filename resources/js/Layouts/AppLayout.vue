<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const activeTenant = computed(() => page.props.activeTenant ?? null);
const tenants = computed(() => page.props.tenants ?? []);
const flash = computed(() => page.props.flash ?? {});

function switchTenant(event) {
    const raw = event.target.value;
    const tenantId = raw === '' ? null : Number(raw);
    if (tenantId === (activeTenant.value?.id ?? null)) {
        return;
    }

    router.post('/tenants/switch', { tenant_id: tenantId });
}

function logout() {
    router.post('/logout');
}
</script>

<template>
    <div class="min-h-screen bg-stone-50 text-stone-900 flex flex-col">
        <a
            href="#main-content"
            class="visually-hidden focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-amber-700 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white"
        >
            Skip to main content
        </a>

        <header class="border-b border-stone-200 bg-white/95 backdrop-blur">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-3 sm:px-6">
                <div class="flex items-center gap-6">
                    <Link
                        :href="user ? '/dashboard' : '/'"
                        class="inline-flex items-center gap-2 text-lg font-semibold tracking-tight text-stone-900"
                    >
                        <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-amber-700 text-sm font-bold text-white">
                            W
                        </span>
                        <span>WedMoments</span>
                    </Link>

                    <nav v-if="user" aria-label="Primary" class="flex items-center gap-4 text-sm font-medium">
                        <Link
                            href="/dashboard"
                            class="rounded-md px-2.5 py-2 text-stone-700 hover:bg-stone-100 hover:text-stone-950"
                        >
                            Dashboard
                        </Link>
                        <Link
                            v-if="activeTenant || user.is_super_admin"
                            href="/events"
                            class="rounded-md px-2.5 py-2 text-stone-700 hover:bg-stone-100 hover:text-stone-950"
                        >
                            Events
                        </Link>
                        <Link
                            v-if="activeTenant"
                            :href="`/tenants/${activeTenant.id}/settings`"
                            class="rounded-md px-2.5 py-2 text-stone-700 hover:bg-stone-100 hover:text-stone-950"
                        >
                            Workspace
                        </Link>
                        <Link
                            v-if="user.is_super_admin"
                            href="/admin/tenants"
                            class="rounded-md px-2.5 py-2 text-amber-800 hover:bg-amber-50"
                        >
                            Platform Admin
                        </Link>
                        <Link
                            href="/account"
                            class="rounded-md px-2.5 py-2 text-stone-700 hover:bg-stone-100 hover:text-stone-950"
                        >
                            Account
                        </Link>
                    </nav>
                </div>

                <div class="flex items-center gap-3">
                    <template v-if="user">
                        <div v-if="tenants.length > 1 || (user.is_super_admin && tenants.length > 0)" class="flex items-center gap-2">
                            <label for="tenant-switcher" class="visually-hidden">Switch workspace</label>
                            <select
                                id="tenant-switcher"
                                :value="activeTenant?.id ?? ''"
                                @change="switchTenant"
                                class="min-h-11 rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-sm text-stone-800"
                            >
                                <option v-if="user.is_super_admin" value="">
                                    All Workspaces (Admin)
                                </option>
                                <option v-for="t in tenants" :key="t.id" :value="t.id">
                                    {{ t.name }}
                                </option>
                            </select>
                        </div>
                        <span
                            v-else-if="activeTenant"
                            class="hidden rounded-full bg-stone-100 px-3 py-1 text-xs font-medium text-stone-700 sm:inline-block"
                        >
                            {{ activeTenant.name }}
                        </span>

                        <button
                            type="button"
                            @click="logout"
                            class="min-h-11 rounded-lg border border-stone-300 bg-white px-3.5 py-2 text-sm font-medium text-stone-700 hover:bg-stone-100"
                        >
                            Sign out
                        </button>
                    </template>
                    <template v-else>
                        <Link
                            href="/login"
                            class="min-h-11 inline-flex items-center rounded-lg bg-amber-700 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-800"
                        >
                            Partner & Owner Sign in
                        </Link>
                    </template>
                </div>
            </div>
        </header>

        <div class="mx-auto w-full max-w-6xl px-4 pt-4 sm:px-6" aria-live="polite">
            <div
                v-if="flash.status"
                role="status"
                class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"
            >
                {{ flash.status }}
            </div>
            <div
                v-if="flash.error"
                role="alert"
                class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
            >
                {{ flash.error }}
            </div>
        </div>

        <main id="main-content" tabindex="-1" class="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6">
            <slot />
        </main>

        <footer class="border-t border-stone-200 bg-white py-6 text-center text-xs text-stone-500">
            WedMoments — Every Moment Deserves to Be Remembered · Powered by <span class="font-semibold text-stone-700">YTCode</span>
        </footer>
    </div>
</template>
