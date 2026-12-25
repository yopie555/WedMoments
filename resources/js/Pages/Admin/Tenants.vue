<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    tenants: { type: Object, required: true },
    plans: { type: Array, default: () => [] },
    invitations: { type: Array, default: () => [] },
    creditTransactions: { type: Array, default: () => [] },
    creditOrders: { type: Array, default: () => [] },
});

const inviteForm = useForm({
    label: '',
    workspace_name: '',
    email: '',
    plan_code: 'premium',
    initial_event_credits: 1,
    expires_in_days: 14,
});

const partnerForm = useForm({
    name: '',
    workspace_name: '',
    city: '',
    email: '',
    password: '',
    plan_code: 'premium',
    initial_event_credits: 1,
    timezone: 'Asia/Jakarta',
});

const creditForm = useForm({
    tenant_id: props.tenants?.data?.[0]?.id ?? '',
    delta: 1,
    amount_idr: 250000,
    note: '',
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

function topUpCredits() {
    if (!creditForm.tenant_id) return;

    creditForm.post(`/admin/tenants/${creditForm.tenant_id}/credits`, {
        preserveScroll: true,
        onSuccess: () => creditForm.reset('note'),
    });
}

function quickAdjust(tenant, delta) {
    router.post(`/admin/tenants/${tenant.id}/credits`, {
        delta,
        note: delta > 0
            ? `Quick top-up +${delta} credit(s)`
            : `Quick correction ${delta} credit(s)`,
    }, { preserveScroll: true });
}

function confirmOrder(order) {
    router.post(`/admin/credit-orders/${order.id}/confirm`, {}, { preserveScroll: true });
}

function enterWorkspace(tenant) {
    router.post('/tenants/switch', { tenant_id: tenant.id, redirect_to: 'events' });
}

function changeStatus(tenant, event) {
    router.patch(`/admin/tenants/${tenant.id}/status`, { status: event.target.value }, { preserveScroll: true });
}

function changePlan(tenant, event) {
    router.patch(`/admin/tenants/${tenant.id}/plan`, { plan_code: event.target.value }, { preserveScroll: true });
}

function formatIdr(amount) {
    if (amount === null || amount === undefined) return '—';
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount);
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
            <h1 class="text-2xl font-bold tracking-tight text-stone-950">Platform Owner &amp; Partner WO Console</h1>
            <p class="mt-1 text-sm text-stone-600">
                Public sign-up is disabled. Issue special WO access and manage pay-per-event credits below.
            </p>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="rounded-2xl border border-stone-200 bg-white p-6">
                <h2 class="text-lg font-semibold text-stone-950">1. Generate Special WO Invite Link</h2>
                <p class="mt-1 text-xs text-stone-500">
                    Share a private one-time link (<code>/register?invite=...</code>) with initial event credits pre-loaded.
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

                    <div class="grid gap-3 sm:grid-cols-4">
                        <div class="sm:col-span-1">
                            <label for="inv-email" class="block text-xs font-medium text-stone-700">Lock email</label>
                            <input
                                id="inv-email"
                                v-model="inviteForm.email"
                                type="email"
                                autocomplete="off"
                                autocapitalize="none"
                                spellcheck="false"
                                placeholder="optional"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
                            <p v-if="inviteForm.errors.email" role="alert" class="mt-1 text-xs text-rose-700">
                                {{ inviteForm.errors.email }}
                            </p>
                        </div>
                        <div>
                            <label for="inv-plan" class="block text-xs font-medium text-stone-700">Tier</label>
                            <select
                                id="inv-plan"
                                v-model="inviteForm.plan_code"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm capitalize text-stone-900"
                            >
                                <option v-for="p in plans" :key="p.code" :value="p.code">{{ p.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label for="inv-credits" class="block text-xs font-medium text-stone-700">Event credits</label>
                            <input
                                id="inv-credits"
                                v-model.number="inviteForm.initial_event_credits"
                                type="number"
                                min="0"
                                max="1000"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
                        </div>
                        <div>
                            <label for="inv-expires" class="block text-xs font-medium text-stone-700">Valid (days)</label>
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
                    Immediately create a dedicated WO workspace, credentials, and initial paid Event Credits.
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

                    <div class="grid gap-3 sm:grid-cols-4">
                        <div>
                            <label for="part-plan" class="block text-xs font-medium text-stone-700">Tier</label>
                            <select
                                id="part-plan"
                                v-model="partnerForm.plan_code"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm capitalize text-stone-900"
                            >
                                <option v-for="p in plans" :key="p.code" :value="p.code">{{ p.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label for="part-credits" class="block text-xs font-medium text-stone-700">Event credits</label>
                            <input
                                id="part-credits"
                                v-model.number="partnerForm.initial_event_credits"
                                type="number"
                                min="0"
                                max="1000"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
                        </div>
                        <div>
                            <label for="part-city" class="block text-xs font-medium text-stone-700">City</label>
                            <input
                                id="part-city"
                                v-model="partnerForm.city"
                                type="text"
                                placeholder="e.g. Bandung"
                                class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                            >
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
            <h2 class="text-lg font-semibold text-stone-950">3. Top-Up / Adjust Event Credits (Pay-Per-Event)</h2>
            <p class="mt-1 text-xs text-stone-500">
                Record paid event credit top-ups (e.g. <code>+5</code>) or enter a negative number (e.g. <code>-1</code>, <code>-5</code>) to correct a mistake.
            </p>

            <form @submit.prevent="topUpCredits" class="mt-4 grid gap-3 sm:grid-cols-5">
                <div class="sm:col-span-2">
                    <label for="cred-tenant" class="block text-xs font-medium text-stone-700">Partner Workspace</label>
                    <select
                        id="cred-tenant"
                        v-model="creditForm.tenant_id"
                        required
                        class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                    >
                        <option v-for="t in tenants.data" :key="t.id" :value="t.id">
                            {{ t.name }} ({{ t.event_credits }} credit)
                        </option>
                    </select>
                </div>
                <div>
                    <label for="cred-delta" class="block text-xs font-medium text-stone-700">Credits (+/-)</label>
                    <input
                        id="cred-delta"
                        v-model.number="creditForm.delta"
                        type="number"
                        min="-1000"
                        max="1000"
                        required
                        class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                    >
                    <p v-if="creditForm.errors.delta" role="alert" class="mt-1 text-xs text-rose-700">
                        {{ creditForm.errors.delta }}
                    </p>
                </div>
                <div>
                    <label for="cred-amount" class="block text-xs font-medium text-stone-700">Amount IDR</label>
                    <input
                        id="cred-amount"
                        v-model.number="creditForm.amount_idr"
                        type="number"
                        min="0"
                        step="1000"
                        placeholder="250000"
                        class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                    >
                </div>
                <div class="flex flex-col justify-end">
                    <button
                        type="submit"
                        :disabled="creditForm.processing"
                        class="min-h-11 w-full rounded-xl bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-60"
                    >
                        {{ creditForm.processing ? 'Saving...' : 'Apply Credits' }}
                    </button>
                </div>
                <div class="sm:col-span-5">
                    <label for="cred-note" class="block text-xs font-medium text-stone-700">Payment / Invoice Note</label>
                    <input
                        id="cred-note"
                        v-model="creditForm.note"
                        type="text"
                        placeholder="e.g. Transfer BCA Paket 5 Event - Inv #012"
                        class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                    >
                </div>
            </form>
        </section>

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
                            <th scope="col" class="py-2 pr-4">Tier &amp; Credits</th>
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
                                <span class="capitalize font-medium">{{ inv.plan_code }}</span> ·
                                <span class="font-semibold">{{ inv.initial_event_credits }} credit(s)</span>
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
            <h2 class="text-lg font-semibold text-stone-950">Active Workspaces &amp; Partner WOs</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <caption class="visually-hidden">Registered WedMoments tenants</caption>
                    <thead>
                        <tr class="border-b border-stone-200 text-xs uppercase tracking-wider text-stone-500">
                            <th scope="col" class="py-2 pr-4">Workspace</th>
                            <th scope="col" class="py-2 pr-4">Owner</th>
                            <th scope="col" class="py-2 pr-4">Event Credits</th>
                            <th scope="col" class="py-2 pr-4">Tier</th>
                            <th scope="col" class="py-2 pr-4">Events / Inspect</th>
                            <th scope="col" class="py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="tenant in tenants.data" :key="tenant.id">
                            <td class="py-3 pr-4">
                                <div class="font-medium text-stone-900">{{ tenant.name }}</div>
                                <div class="text-xs text-stone-500">
                                    {{ tenant.slug }}<span v-if="tenant.city"> · {{ tenant.city }}</span>
                                </div>
                            </td>
                            <td class="py-3 pr-4 text-stone-700">
                                <div>{{ tenant.owner?.name ?? '—' }}</div>
                                <div v-if="tenant.owner?.email" class="text-xs text-stone-500">{{ tenant.owner.email }}</div>
                            </td>
                            <td class="py-3 pr-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="min-w-6 font-bold text-stone-950">{{ tenant.event_credits }}</span>
                                    <button
                                        type="button"
                                        :disabled="tenant.event_credits < 5"
                                        @click="quickAdjust(tenant, -5)"
                                        class="rounded-md border border-rose-200 bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-800 hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-40"
                                    >
                                        -5
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="tenant.event_credits < 1"
                                        @click="quickAdjust(tenant, -1)"
                                        class="rounded-md border border-rose-200 bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-800 hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-40"
                                    >
                                        -1
                                    </button>
                                    <button
                                        type="button"
                                        @click="quickAdjust(tenant, 1)"
                                        class="rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100"
                                    >
                                        +1
                                    </button>
                                    <button
                                        type="button"
                                        @click="quickAdjust(tenant, 5)"
                                        class="rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100"
                                    >
                                        +5
                                    </button>
                                </div>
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
                                <div class="text-xs text-stone-600">{{ tenant.events_count }} events · {{ tenant.members_count }} members</div>
                                <div class="mt-1 flex flex-wrap gap-1.5">
                                    <a
                                        :href="`/events?tenant_id=${tenant.id}`"
                                        class="rounded-md border border-stone-300 bg-white px-2 py-0.5 text-[11px] font-semibold text-stone-800 hover:bg-stone-100"
                                    >
                                        View Events &amp; Photos
                                    </a>
                                    <button
                                        v-if="tenant.status === 'active'"
                                        type="button"
                                        @click="enterWorkspace(tenant)"
                                        class="rounded-md bg-stone-900 px-2 py-0.5 text-[11px] font-semibold text-white hover:bg-stone-800"
                                    >
                                        Open Workspace
                                    </button>
                                </div>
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

        <section v-if="creditOrders.length > 0" class="mt-6 rounded-2xl border border-stone-200 bg-white p-6">
            <h2 class="text-lg font-semibold text-stone-950">WO Credit Orders</h2>
            <p class="mt-1 text-xs text-stone-500">
                Approve bank transfers / QRIS confirmations from partner WOs to release their Event Credits.
            </p>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-stone-200 text-xs uppercase tracking-wider text-stone-500">
                            <th scope="col" class="py-2 pr-4">Order Code</th>
                            <th scope="col" class="py-2 pr-4">Workspace</th>
                            <th scope="col" class="py-2 pr-4">Credits</th>
                            <th scope="col" class="py-2 pr-4">Amount (IDR)</th>
                            <th scope="col" class="py-2 pr-4">Status</th>
                            <th scope="col" class="py-2">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="order in creditOrders" :key="order.id">
                            <td class="py-2.5 pr-4 font-mono text-xs font-semibold text-stone-900">{{ order.order_code }}</td>
                            <td class="py-2.5 pr-4 text-xs text-stone-700">
                                <div class="font-medium text-stone-900">{{ order.tenant_name }}</div>
                                <div v-if="order.user_email" class="text-stone-500">{{ order.user_email }}</div>
                            </td>
                            <td class="py-2.5 pr-4 font-semibold text-stone-900">+{{ order.credits }}</td>
                            <td class="py-2.5 pr-4 text-stone-700">{{ formatIdr(order.amount_idr) }}</td>
                            <td class="py-2.5 pr-4">
                                <span
                                    class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium capitalize"
                                    :class="{
                                        'bg-emerald-100 text-emerald-800': order.status === 'paid',
                                        'bg-amber-100 text-amber-900': order.status === 'pending',
                                        'bg-stone-100 text-stone-600': order.status === 'cancelled' || order.status === 'expired',
                                    }"
                                >
                                    {{ order.status }}
                                </span>
                            </td>
                            <td class="py-2.5">
                                <button
                                    v-if="order.status === 'pending'"
                                    type="button"
                                    @click="confirmOrder(order)"
                                    class="min-h-9 rounded-lg bg-emerald-700 px-3 py-1 text-xs font-semibold text-white hover:bg-emerald-800"
                                >
                                    Confirm Paid &amp; Credit
                                </button>
                                <span v-else class="text-xs text-stone-400">—</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="mt-6 rounded-2xl border border-stone-200 bg-white p-6">
            <h2 class="text-lg font-semibold text-stone-950">Recent Credit Transactions</h2>
            <div v-if="creditTransactions.length === 0" class="mt-3 text-sm text-stone-500">
                No credit transactions recorded yet.
            </div>
            <div v-else class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-stone-200 text-xs uppercase tracking-wider text-stone-500">
                            <th scope="col" class="py-2 pr-4">Workspace</th>
                            <th scope="col" class="py-2 pr-4">Type</th>
                            <th scope="col" class="py-2 pr-4">Delta</th>
                            <th scope="col" class="py-2 pr-4">Balance</th>
                            <th scope="col" class="py-2 pr-4">Amount (IDR)</th>
                            <th scope="col" class="py-2">Note</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        <tr v-for="tx in creditTransactions" :key="tx.id">
                            <td class="py-2.5 pr-4 font-medium text-stone-900">{{ tx.tenant_name }}</td>
                            <td class="py-2.5 pr-4 text-xs capitalize text-stone-600">{{ tx.type.replace('_', ' ') }}</td>
                            <td class="py-2.5 pr-4 font-semibold" :class="tx.delta > 0 ? 'text-emerald-700' : 'text-rose-700'">
                                {{ tx.delta > 0 ? `+${tx.delta}` : tx.delta }}
                            </td>
                            <td class="py-2.5 pr-4 text-stone-800">{{ tx.balance_after }}</td>
                            <td class="py-2.5 pr-4 text-stone-600">{{ formatIdr(tx.amount_idr) }}</td>
                            <td class="py-2.5 text-stone-600">{{ tx.note || tx.event_title || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AppLayout>
</template>
