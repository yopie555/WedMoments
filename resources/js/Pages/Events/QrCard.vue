<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    event: { type: Object, required: true },
    qrTargetUrl: { type: String, required: true },
    qrSvg: { type: String, required: true },
});

const headline = ref(props.event.title);
const subline = ref(props.event.subtitle || 'Capture & Share Your Favorite Moments');
const ctaTitle = ref('Scan QR untuk Foto & Twibbon');
const ctaSteps = ref('1. Scan QR Code  ·  2. Pilih Frame  ·  3. Foto & Bagikan');
const theme = ref('ivory');
const showVenue = ref(true);
const showDate = ref(true);
const downloadingPng = ref(false);

function printCard() {
    window.print();
}

async function downloadPosterPng() {
    downloadingPng.value = true;
    try {
        const width = 1200;
        const height = 1680;
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');

        const isDark = theme.value === 'dark';
        const isRose = theme.value === 'rose';

        ctx.fillStyle = isDark ? '#1c1917' : isRose ? '#fff1f2' : '#fffbeb';
        ctx.fillRect(0, 0, width, height);

        // Decorative border
        ctx.strokeStyle = isDark ? '#d97706' : props.event.primary_color || '#b45309';
        ctx.lineWidth = 10;
        ctx.strokeRect(48, 48, width - 96, height - 96);
        ctx.lineWidth = 2;
        ctx.strokeRect(68, 68, width - 136, height - 136);

        ctx.textAlign = 'center';
        ctx.fillStyle = isDark ? '#fbbf24' : '#92400e';
        ctx.font = '600 28px system-ui, -apple-system, sans-serif';
        ctx.fillText('DIGITAL PHOTO BOOTH', width / 2, 165);

        ctx.fillStyle = isDark ? '#ffffff' : '#1c1917';
        ctx.font = '700 66px Georgia, serif';
        ctx.fillText(headline.value.slice(0, 32), width / 2, 265);

        ctx.fillStyle = isDark ? '#d6d3d1' : '#57534e';
        ctx.font = '500 34px system-ui, -apple-system, sans-serif';
        ctx.fillText(subline.value.slice(0, 48), width / 2, 330);

        const metaParts = [
            showDate.value ? props.event.event_date : null,
            showVenue.value ? props.event.venue_name : null,
            showVenue.value ? props.event.city : null,
        ].filter(Boolean);

        if (metaParts.length > 0) {
            ctx.fillStyle = isDark ? '#a8a29e' : '#78716c';
            ctx.font = '500 26px system-ui, -apple-system, sans-serif';
            ctx.fillText(metaParts.join(' · '), width / 2, 385);
        }

        // White QR Backing card
        const qrBoxSize = 680;
        const qrX = (width - qrBoxSize) / 2;
        const qrY = 460;
        ctx.fillStyle = '#ffffff';
        ctx.beginPath();
        ctx.roundRect(qrX - 36, qrY - 36, qrBoxSize + 72, qrBoxSize + 72, 36);
        ctx.fill();

        const svgBlob = new Blob([props.qrSvg], { type: 'image/svg+xml;charset=utf-8' });
        const svgUrl = URL.createObjectURL(svgBlob);
        try {
            const img = await new Promise((resolve, reject) => {
                const image = new Image();
                image.onload = () => resolve(image);
                image.onerror = reject;
                image.src = svgUrl;
            });
            ctx.drawImage(img, qrX, qrY, qrBoxSize, qrBoxSize);
        } finally {
            URL.revokeObjectURL(svgUrl);
        }

        ctx.fillStyle = isDark ? '#ffffff' : '#1c1917';
        ctx.font = '700 42px system-ui, -apple-system, sans-serif';
        ctx.fillText(ctaTitle.value, width / 2, 1295);

        ctx.fillStyle = isDark ? '#d6d3d1' : '#57534e';
        ctx.font = '500 28px system-ui, -apple-system, sans-serif';
        ctx.fillText(ctaSteps.value, width / 2, 1360);

        ctx.fillStyle = isDark ? '#78716c' : '#a8a29e';
        ctx.font = '500 22px system-ui, -apple-system, sans-serif';
        ctx.fillText('WedMoments · Powered by YTCode', width / 2, 1550);

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
        if (blob) {
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `qr-poster-${props.event.slug}.png`;
            link.click();
            URL.revokeObjectURL(url);
        }
    } finally {
        downloadingPng.value = false;
    }
}
</script>

<template>
    <Head :title="`Printable QR Card — ${event.title}`" />
    <AppLayout>
        <div class="print:hidden flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">Printable QR Table Card / Poster</h1>
                <p class="mt-1 text-sm text-stone-600">
                    Customize and print A5 tent cards or download a high-res PNG poster for reception tables.
                </p>
            </div>
            <Link :href="`/events/${event.id}`" class="text-sm font-medium text-stone-700 hover:underline">
                Back to event
            </Link>
        </div>

        <div class="mt-6 grid gap-8 lg:grid-cols-5">
            <section class="print:hidden lg:col-span-2 rounded-2xl border border-stone-200 bg-white p-6 space-y-4 h-fit">
                <h2 class="text-base font-semibold text-stone-950">Customize Poster</h2>

                <div>
                    <label for="qr-head" class="block text-xs font-medium text-stone-700">Event Title</label>
                    <input id="qr-head" v-model="headline" type="text" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm">
                </div>

                <div>
                    <label for="qr-sub" class="block text-xs font-medium text-stone-700">Subtitle</label>
                    <input id="qr-sub" v-model="subline" type="text" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm">
                </div>

                <div>
                    <label for="qr-cta" class="block text-xs font-medium text-stone-700">Scan Call-to-Action</label>
                    <input id="qr-cta" v-model="ctaTitle" type="text" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm">
                </div>

                <div>
                    <label for="qr-steps" class="block text-xs font-medium text-stone-700">3-Step Guest Guide</label>
                    <input id="qr-steps" v-model="ctaSteps" type="text" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm">
                </div>

                <div>
                    <span class="block text-xs font-medium text-stone-700">Card Theme</span>
                    <div class="mt-1.5 grid grid-cols-3 gap-2">
                        <button
                            v-for="opt in [
                                { id: 'ivory', label: 'Warm Ivory' },
                                { id: 'rose', label: 'Blush Rose' },
                                { id: 'dark', label: 'Black Gold' },
                            ]"
                            :key="opt.id"
                            type="button"
                            @click="theme = opt.id"
                            class="min-h-10 rounded-xl border px-2 py-1.5 text-xs font-semibold"
                            :class="theme === opt.id ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-300 bg-white text-stone-700'"
                        >
                            {{ opt.label }}
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap gap-4 pt-1 text-xs">
                    <label class="inline-flex items-center gap-2 text-stone-700">
                        <input v-model="showDate" type="checkbox" class="h-4 w-4 accent-amber-700"> Show date
                    </label>
                    <label class="inline-flex items-center gap-2 text-stone-700">
                        <input v-model="showVenue" type="checkbox" class="h-4 w-4 accent-amber-700"> Show venue &amp; city
                    </label>
                </div>

                <div class="flex flex-col gap-2 pt-3 border-t border-stone-100">
                    <button
                        type="button"
                        @click="printCard"
                        class="min-h-11 rounded-xl bg-stone-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-stone-800"
                    >
                        Print / Save as PDF
                    </button>
                    <button
                        type="button"
                        :disabled="downloadingPng"
                        @click="downloadPosterPng"
                        class="min-h-11 rounded-xl bg-amber-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-amber-800 disabled:opacity-60"
                    >
                        {{ downloadingPng ? 'Generating PNG...' : 'Download Poster PNG (1200×1680)' }}
                    </button>
                </div>
            </section>

            <section class="lg:col-span-3 flex justify-center">
                <article
                    class="w-full max-w-md rounded-3xl p-8 text-center shadow-lg border-4 print:shadow-none print:max-w-none print:w-[148mm]"
                    :class="{
                        'bg-amber-50 border-amber-700 text-stone-900': theme === 'ivory',
                        'bg-rose-50 border-rose-700 text-stone-900': theme === 'rose',
                        'bg-stone-900 border-amber-500 text-white': theme === 'dark',
                    }"
                >
                    <div
                        class="rounded-2xl border p-6"
                        :class="theme === 'dark' ? 'border-amber-500/40' : 'border-stone-900/15'"
                    >
                        <p
                            class="text-[11px] font-bold uppercase tracking-[0.2em]"
                            :class="theme === 'dark' ? 'text-amber-300' : 'text-amber-800'"
                        >
                            Digital Photo Booth
                        </p>
                        <h2 class="mt-2 font-serif text-3xl font-bold tracking-tight">{{ headline }}</h2>
                        <p class="mt-1 text-sm" :class="theme === 'dark' ? 'text-stone-300' : 'text-stone-600'">
                            {{ subline }}
                        </p>
                        <p
                            v-if="(showDate && event.event_date) || (showVenue && (event.venue_name || event.city))"
                            class="mt-1 text-xs"
                            :class="theme === 'dark' ? 'text-stone-400' : 'text-stone-500'"
                        >
                            {{ [showDate ? event.event_date : null, showVenue ? event.venue_name : null, showVenue ? event.city : null].filter(Boolean).join(' · ') }}
                        </p>

                        <div class="mx-auto mt-6 inline-block rounded-2xl bg-white p-4 shadow-xs">
                            <div class="h-56 w-56 [&>svg]:h-full [&>svg]:w-full" v-html="qrSvg"></div>
                        </div>

                        <p class="mt-6 text-lg font-bold">{{ ctaTitle }}</p>
                        <p class="mt-1 text-xs" :class="theme === 'dark' ? 'text-stone-300' : 'text-stone-600'">
                            {{ ctaSteps }}
                        </p>

                        <p class="mt-6 text-[10px]" :class="theme === 'dark' ? 'text-stone-500' : 'text-stone-400'">
                            {{ qrTargetUrl }} · WedMoments by YTCode
                        </p>
                    </div>
                </article>
            </section>
        </div>
    </AppLayout>
</template>
