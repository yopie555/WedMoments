<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    tenants: { type: Object, required: true },
    plans: { type: Array, default: () => [] },
    invitations: { type: Array, default: () => [] },
});

const inviteForm = useForm({
    label: '',
    workspace_name: '',
    email: '',
    plan_code: 'premium',
    expires_in_days: 14,
});

const partnerForm = useForm({
    name: '',
    workspace_name: '',
    email: '',
    password: '',
    plan_code: 'premium',
    timezone: 'Asia/Jakarta',
});

const showPartnerPassword = ref(false);
const copiedInviteId = ref(null);
const copyStatus = ref('');
let copyTimer = null;
let lastAnnouncement = '';

function createInvite() {
    inviteForm.post('/admin/invitations', {
        preserveScroll: true,
        onSuccess: () => inviteForm.reset('label', 'workspace_name', 'email'),
    });
}

function revokeInvite(invitation) {
    router.patch(`/admin/invitations/${invitation.id}/revoke`, {}, { preserveScroll: true });
}

function provisionPartner() {
    partnerForm.post('/admin/tenants', {
        preserveScroll: true,
        onSuccess: () => partnerForm.reset('name', 'workspace_name', 'email', 'password'),
    });
}

function changeStatus(tenant, event) {
    router.patch(`/admin/tenants/${tenant.id}/status`, { status: event.target.value }, { preserveScroll: true });
}

function changePlan(tenant, event) {
    router.patch(`/admin/tenants/${tenant.id}/plan`, { plan_code: event.target.value }, { preserveScroll: true });
}

async function copyInviteUrl(invitation) {
    if (!invitation?.invite_url) return;

    clearTimeout(copyTimer);
    let ok = false;
    try {
        await navigator.clipboard.writeText(invitation.invite_url);
        ok = true;
    } catch {
        const field = Object.assign(document.createElement('textarea'), { value: invitation.invite_url });
        field.setAttribute('readonly', '');
        field.style.cssText = 'position:fixed;inset-block-start:0;opacity:0';
        document.body.append(field);
        field.select();
        try {
            ok = document.execCommand('copy');
        } finally {
            field.remove();
        }
    }

    copiedInviteId.value = ok ? invitation.id : null;
    let message = ok ? 'Copied invite link' : 'Copy failed';
    if (message === lastAnnouncement) {
        message += '\u00A0';
    }
    lastAnnouncement = message;
    copyStatus.value = message;

    copyTimer = setTimeout(() => {
        copiedInviteId.value = null;
        copyStatus.value = '';
    }, 2200);
}
</script>

<template>
    <Head title="Platform Tenants & Partner WO Access" />
    <AppLayout>
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-stone-950">Platform Owner & Partner WO Console</h1>
            <p class="mt-1 text-sm text-stone-600">
                Public sign-up is disabled. Grant dedicated access to partner Wedding Organizers via one-time invite links or direct account creation.
            </p>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-lg font-semibold text-stone-950">1. Generate Special WO Invite Link</h2>
                <p class="mt-1 text-xs text-stone-500">
                    Share a private one-time link (`/register?invite=...`) so the WO can set up their own password and studio profile.
                </p>

                <form @submit.prevent="createInvite" class="mt-4 space-y-3">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="inv-label" class="block text-xs font-medium text-stone-700">Partner label / note</label>
                            <input
                                id="inv-label"
                                v-model="inviteForm.label"
                                type="text"
                                placeholder="e.g. Mitra WO Bandung"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
                        </div>
                        <div>
                            <label for="inv-workspace" class="block text-xs font-medium text-stone-700">Pre-fill WO name (optional)</label>
                            <input
                                id="inv-workspace"
                                v-model="inviteForm.workspace_name"
                                type="text"
                                placeholder="e.g. Magnolia Wedding"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-1">
                            <label for="inv-email" class="block text-xs font-medium text-stone-700">Lock email (optional)</label>
                            <input
                                id="inv-email"
                                v-model="inviteForm.email"
                                type="email"
                                autocomplete="off"
                                autocapitalize="none"
                                spellcheck="false"
                                placeholder="wo@example.com"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
                            <p v-if="inviteForm.errors.email" role="alert" class="mt-1 text-xs text-rose-700">
                                {{ inviteForm.errors.email }}
                            </p>
                        </div>
                        <div>
                            <label for="inv-plan" class="block text-xs font-medium text-stone-700">Assigned plan</label>
                            <select
                                id="inv-plan"
                                v-model="inviteForm.plan_code"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm capitalize text-stone-900"
                            >
                                <option v-for="p in plans" :key="p.code" :value="p.code">{{ p.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label for="inv-expires" class="block text-xs font-medium text-stone-700">Valid for (days)</label>
                            <input
                                id="inv-expires"
                                v-model.number="inviteForm.expires_in_days"
                                type="number"
                                min="1"
                                max="365"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="inviteForm.processing"
                        class="min-h-11 w-full rounded-xl bg-amber-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-amber-800 disabled:opacity-60"
                    >
                        {{ inviteForm.processing ? 'Generating...' : 'Generate Partner Invite Link' }}
                    </button>
                </form>
            </section>

            <section class="rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-lg font-semibold text-stone-950">2. Direct Partner WO Account Creation</h2>
                <p class="mt-1 text-xs text-stone-500">
                    Or immediately create a dedicated WO workspace + login credentials and hand them over directly.
                </p>

                <form @submit.prevent="provisionPartner" class="mt-4 space-y-3">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="part-name" class="block text-xs font-medium text-stone-700">PIC / Owner name</label>
                            <input
                                id="part-name"
                                v-model="partnerForm.name"
                                type="text"
                                required
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
                            <p v-if="partnerForm.errors.name" role="alert" class="mt-1 text-xs text-rose-700">
                                {{ partnerForm.errors.name }}
                            </p>
                        </div>
                        <div>
                            <label for="part-workspace" class="block text-xs font-medium text-stone-700">WO / Studio name</label>
                            <input
                                id="part-workspace"
                                v-model="partnerForm.workspace_name"
                                type="text"
                                required
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
                            <p v-if="partnerForm.errors.workspace_name" role="alert" class="mt-1 text-xs text-rose-700">
                                {{ partnerForm.errors.workspace_name }}
                            </p>
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="part-email" class="block text-xs font-medium text-stone-700">Login email</label>
                            <input
                                id="part-email"
                                v-model="partnerForm.email"
                                type="email"
                                autocomplete="off"
                                autocapitalize="none"
                                spellcheck="false"
                                required
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
                            <p v-if="partnerForm.errors.email" role="alert" class="mt-1 text-xs text-rose-700">
                                {{ partnerForm.errors.email }}
                            </p>
                        </div>
                        <div>
                            <div class="flex items-center justify-between">
                                <label for="part-password" class="block text-xs font-medium text-stone-700">Initial password</label>
                                <button
                                    type="button"
                                    :aria-pressed="showPartnerPassword"
                                    @click="showPartnerPassword = !showPartnerPassword"
                                    class="text-[11px] font-medium text-amber-800 hover:underline"
                                >
                                    {{ showPartnerPassword ? 'Hide' : 'Show' }}
                                </button>
                            </div>
                            <input
                                id="part-password"
                                v-model="partnerForm.password"
                                :type="showPartnerPassword ? 'text' : 'password'"
                                autocomplete="new-password"
                                minlength="8"
                                required
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
                            <p v-if="partnerForm.errors.password" role="alert" class="mt-1 text-xs text-rose-700">
                                {{ partnerForm.errors.password }}
                            </p>
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="part-plan" class="block text-xs font-medium text-stone-700">Plan</label>
                            <select
                                id="part-plan"
                                v-model="partnerForm.plan_code"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm capitalize text-stone-900"
                            >
                                <option v-for="p in plans" :key="p.code" :value="p.code">{{ p.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label for="part-tz" class="block text-xs font-medium text-stone-700">Timezone</label>
                            <select
                                id="part-tz"
                                v-model="partnerForm.timezone"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
                                <option value="Asia/Jakarta">Asia/Jakarta</option>
                                <option value="Asia/Makassar">Asia/Makassar</option>
                                <option value="Asia/Jayapura">Asia/Jayapura</option>
                                <option value="Asia/Singapore">Asia/Singapore</option>
                                <option value="UTC">UTC</option>
                            </select>
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="partnerForm.processing"
                        class="min-h-11 w-full rounded-xl bg-stone-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-stone-800 disabled:opacity-60"
                    >
                        {{ partnerForm.processing ? 'Provisioning...' : 'Create Partner WO Workspace' }}
                    </button>
                </form>
            </section>
        </div>

        <section class="mt-6 rounded-2xl border border-stone-200 bg-white p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-semibold text-stone-950">Partner WO Invitation Links</h2>
                <span role="status" class="text-xs font-medium text-emerald-700">{{ copyStatus }}</span>
            </div>

            <div v-if="invitations.length === 0" class="mt-4 rounded-xl bg-stone-50 px-4 py-6 text-center text-sm text-stone-500">
                No partner invitation links generated yet.
            </div>

            <div v-else class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-stone-200 text-xs uppercase tracking-wider text-stone-500">
                            <th scope="col" class="py-2 pr-4">Partner / Note</th>
                            <th scope="col" class="py-2 pr-4">Plan & Lock</th>
                            <th scope="col" class="py-2 pr-4">Status</th>
                            <th scope="col" class="py-2">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="inv in invitations" :key="inv.id">
                            <td class="py-3 pr-4">
                                <div class="font-medium text-stone-900">
                                    {{ inv.label || inv.workspace_name || 'Partner WO Invite' }}
                                </div>
                                <div v-if="inv.created_tenant" class="text-xs text-emerald-700">
                                    Activated: {{ inv.created_tenant.name }} ({{ inv.used_by?.email }})
                                </div>
                                <div v-else class="max-w-xs truncate font-mono text-[11px] text-stone-500">
                                    {{ inv.invite_url }}
                                </div>
                            </td>
                            <td class="py-3 pr-4 text-xs text-stone-700">
                                <span class="capitalize font-medium">{{ inv.plan_code }}</span>
                                <div v-if="inv.email" class="text-stone-500">Email: {{ inv.email }}</div>
                            </td>
                            <td class="py-3 pr-4">
                                <span
                                    class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium capitalize"
                                    :class="{
                                        'bg-emerald-100 text-emerald-800': inv.status === 'active',
                                        'bg-stone-100 text-stone-700': inv.status === 'used',
                                        'bg-rose-100 text-rose-800': inv.status === 'revoked' || inv.status === 'expired',
                                    }"
                                >
                                    {{ inv.status }}
                                </span>
                            </td>
                            <td class="py-3">
                                <div v-if="inv.status === 'active'" class="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        @click="copyInviteUrl(inv)"
                                        :aria-label="`Copy invite link for ${inv.label || inv.workspace_name || inv.id}`"
                                        class="min-h-9 rounded-lg border border-stone-300 bg-white px-3 py-1 text-xs font-medium text-stone-700 hover:bg-stone-100"
                                    >
                                        {{ copiedInviteId === inv.id ? 'Copied!' : 'Copy link' }}
                                    </button>
                                    <button
                                        type="button"
                                        @click="revokeInvite(inv)"
                                        class="min-h-9 rounded-lg border border-rose-200 bg-rose-50 px-3 py-1 text-xs font-medium text-rose-700 hover:bg-rose-100"
                                    >
                                        Revoke
                                    </button>
                                </div>
                                <span v-else class="text-xs text-stone-400">—</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="mt-6 rounded-2xl border border-stone-200 bg-white p-6">
            <h2 class="text-lg font-semibold text-stone-950">Active Workspaces & Partner WOs</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <caption class="visually-hidden">Registered WedMoments tenants</caption>
                    <thead>
                        <tr class="border-b border-stone-200 text-xs uppercase tracking-wider text-stone-500">
                            <th scope="col" class="py-2 pr-4">Workspace</th>
                            <th scope="col" class="py-2 pr-4">Owner</th>
                            <th scope="col" class="py-2 pr-4">Plan</th>
                            <th scope="col" class="py-2 pr-4">Events / Members</th>
                            <th scope="col" class="py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="tenant in tenants.data" :key="tenant.id">
                            <td class="py-3 pr-4">
                                <div class="font-medium text-stone-900">{{ tenant.name }}</div>
                                <div class="text-xs text-stone-500">{{ tenant.slug }}</div>
                            </td>
                            <td class="py-3 pr-4 text-stone-700">
                                <div>{{ tenant.owner?.name ?? '—' }}</div>
                                <div v-if="tenant.owner?.email" class="text-xs text-stone-500">{{ tenant.owner.email }}</div>
                            </td>
                            <td class="py-3 pr-4">
                                <label :for="`plan-${tenant.id}`" class="visually-hidden">Plan for {{ tenant.name }}</label>
                                <select
                                    :id="`plan-${tenant.id}`"
                                    :value="tenant.plan_code"
                                    @change="changePlan(tenant, $event)"
                                    class="min-h-9 rounded-lg border border-stone-300 bg-white px-2.5 py-1 text-xs capitalize"
                                >
                                    <option v-for="p in plans" :key="p.code" :value="p.code">{{ p.name }}</option>
                                </select>
                            </td>
                            <td class="py-3 pr-4 text-stone-700">
                                {{ tenant.events_count }} events · {{ tenant.members_count }} members
                            </td>
                            <td class="py-3">
                                <label :for="`status-${tenant.id}`" class="visually-hidden">Status for {{ tenant.name }}</label>
                                <select
                                    :id="`status-${tenant.id}`"
                                    :value="tenant.status"
                                    @change="changeStatus(tenant, $event)"
                                    class="min-h-9 rounded-lg border border-stone-300 bg-white px-2.5 py-1 text-xs capitalize"
                                >
                                    <option value="active">Active</option>
                                    <option value="suspended">Suspended</option>
                                    <option value="archived">Archived</option>
                                </select>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AppLayout>
</template>
