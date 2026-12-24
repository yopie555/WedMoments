<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    event: { type: Object, required: true },
    templates: { type: Array, default: () => [] },
    canUpdate: { type: Boolean, default: false },
});

const editingTemplateId = ref(null);
const requireFrame = ref(props.event.require_frame);
const previewCanvasRef = ref(null);
const customPngPreviewUrl = ref('');
const samplePhotoChoice = ref('romantic');
const customSamplePhotoUrl = ref('');
const logoImage = ref(null);
const logoPreviewName = ref('');

const layoutPresets = [
    { id: 'classic_border', label: 'Classic Border' },
    { id: 'polaroid', label: 'Polaroid Card' },
    { id: 'ribbon_bottom', label: 'Bottom Ribbon' },
    { id: 'double_banner', label: 'Top & Bottom' },
    { id: 'minimal_corners', label: 'Minimal Corners' },
];

const typographyOptions = [
    { id: 'serif', label: 'Elegant Serif', font: 'Georgia, "Times New Roman", serif' },
    { id: 'sans', label: 'Modern Sans', font: '"Instrument Sans", ui-sans-serif, system-ui, sans-serif' },
    { id: 'script', label: 'Romantic Italic', font: '"Brush Script MT", "Apple Chancery", Georgia, serif', italic: true },
    { id: 'mono', label: 'Editorial Mono', font: 'ui-monospace, SFMono-Regular, Menlo, monospace' },
];

const sampleBackgrounds = {
    romantic: 'linear-gradient(135deg, #fde68a 0%, #fca5a5 45%, #c084fc 100%)',
    garden: 'linear-gradient(135deg, #bbf7d0 0%, #6ee7b7 45%, #38bdf8 100%)',
    evening: 'linear-gradient(135deg, #1e1b4b 0%, #7c2d12 55%, #b45309 100%)',
};

const form = useForm({
    name: '',
    description: '',
    mode: 'studio',
    layout_style: 'classic_border',
    headline: props.event.title,
    date_label: props.event.event_date || '',
    sub_label: props.event.venue_name || '',
    primary_color: props.event.branding?.primary_color || '#b45309',
    accent_color: props.event.branding?.accent_color || '#fef3c7',
    text_color: '#ffffff',
    typography: 'serif',
    text_align: 'center',
    border_width: 22,
    banner_opacity: 88,
    show_ornaments: true,
    is_published: true,
    is_default: props.templates.length === 0,
    overlay: null,
});

const selectedFontSpec = computed(() => {
    return typographyOptions.find((t) => t.id === form.typography) ?? typographyOptions[0];
});

function hexToRgba(hex, alpha = 1) {
    const clean = (hex || '#b45309').replace('#', '');
    if (clean.length !== 6) {
        return `rgba(180, 83, 9, ${alpha})`;
    }
    const r = parseInt(clean.slice(0, 2), 16);
    const g = parseInt(clean.slice(2, 4), 16);
    const b = parseInt(clean.slice(4, 6), 16);
    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

function drawCornerOrnaments(ctx, size, inset, color) {
    ctx.save();
    ctx.strokeStyle = color;
    ctx.lineWidth = 6;
    const arm = 72;
    const corners = [
        [inset, inset, 1, 1],
        [size - inset, inset, -1, 1],
        [inset, size - inset, 1, -1],
        [size - inset, size - inset, -1, -1],
    ];

    for (const [cx, cy, dx, dy] of corners) {
        ctx.beginPath();
        ctx.moveTo(cx, cy + dy * arm);
        ctx.lineTo(cx, cy);
        ctx.lineTo(cx + dx * arm, cy);
        ctx.stroke();

        ctx.beginPath();
        ctx.arc(cx + dx * 18, cy + dy * 18, 5, 0, Math.PI * 2);
        ctx.fillStyle = color;
        ctx.fill();
    }
    ctx.restore();
}

function renderStudioCanvas() {
    const canvas = previewCanvasRef.value;
    if (!canvas || form.mode !== 'studio') {
        return;
    }

    const size = 1080;
    if (canvas.width !== size || canvas.height !== size) {
        canvas.width = size;
        canvas.height = size;
    }

    const ctx = canvas.getContext('2d');
    ctx.clearRect(0, 0, size, size);

    const bw = Number(form.border_width || 0);
    const opacity = Math.max(0.2, Math.min(1, Number(form.banner_opacity || 88) / 100));
    const primary = form.primary_color || '#b45309';
    const accent = form.accent_color || '#fef3c7';
    const textColor = form.text_color || '#ffffff';
    const fontSpec = selectedFontSpec.value;

    // 1. Border / Frame geometry per layout preset
    if (form.layout_style === 'polaroid') {
        const framePad = Math.max(36, bw + 20);
        const bottomCard = 230;
        ctx.fillStyle = hexToRgba(primary, opacity);
        // Top, left, right, bottom solid polaroid matte
        ctx.fillRect(0, 0, size, framePad);
        ctx.fillRect(0, framePad, framePad, size - framePad - bottomCard);
        ctx.fillRect(size - framePad, framePad, framePad, size - framePad - bottomCard);
        ctx.fillRect(0, size - bottomCard, size, bottomCard);

        ctx.strokeStyle = accent;
        ctx.lineWidth = 4;
        ctx.strokeRect(framePad, framePad, size - framePad * 2, size - framePad - bottomCard);
    } else if (form.layout_style === 'classic_border') {
        if (bw > 0) {
            ctx.strokeStyle = primary;
            ctx.lineWidth = bw;
            ctx.strokeRect(bw / 2, bw / 2, size - bw, size - bw);
        }
        const innerOffset = bw + 18;
        ctx.strokeStyle = accent;
        ctx.lineWidth = 4;
        ctx.strokeRect(innerOffset, innerOffset, size - innerOffset * 2, size - innerOffset * 2);

        const bannerHeight = 185;
        ctx.fillStyle = hexToRgba(primary, opacity);
        ctx.fillRect(bw, size - bw - bannerHeight, size - bw * 2, bannerHeight);
    } else if (form.layout_style === 'ribbon_bottom') {
        const bannerHeight = 200;
        const grad = ctx.createLinearGradient(0, size - bannerHeight - 60, 0, size);
        grad.addColorStop(0, hexToRgba(primary, 0));
        grad.addColorStop(0.35, hexToRgba(primary, opacity * 0.85));
        grad.addColorStop(1, hexToRgba(primary, opacity));
        ctx.fillStyle = grad;
        ctx.fillRect(0, size - bannerHeight - 60, size, bannerHeight + 60);

        if (bw > 0) {
            ctx.fillStyle = accent;
            ctx.fillRect(56, size - bannerHeight + 12, size - 112, 3);
        }
    } else if (form.layout_style === 'double_banner') {
        if (bw > 0) {
            ctx.strokeStyle = primary;
            ctx.lineWidth = bw;
            ctx.strokeRect(bw / 2, bw / 2, size - bw, size - bw);
        }
        const topH = 110;
        const botH = 165;
        ctx.fillStyle = hexToRgba(primary, opacity);
        ctx.fillRect(bw, bw, size - bw * 2, topH);
        ctx.fillRect(bw, size - bw - botH, size - bw * 2, botH);
    } else if (form.layout_style === 'minimal_corners') {
        if (bw > 0) {
            ctx.strokeStyle = hexToRgba(primary, 0.75);
            ctx.lineWidth = Math.max(4, Math.round(bw / 2));
            ctx.strokeRect(20, 20, size - 40, size - 40);
        }
        const grad = ctx.createLinearGradient(0, size - 210, 0, size);
        grad.addColorStop(0, 'rgba(0,0,0,0)');
        grad.addColorStop(1, hexToRgba(primary, opacity * 0.9));
        ctx.fillStyle = grad;
        ctx.fillRect(0, size - 210, size, 210);
    }

    if (form.show_ornaments) {
        drawCornerOrnaments(ctx, size, Math.max(36, bw + 34), accent);
    }

    // 2. Optional Event Logo
    if (logoImage.value) {
        const maxLogo = 110;
        const ratio = Math.min(maxLogo / logoImage.value.width, maxLogo / logoImage.value.height, 1);
        const lw = logoImage.value.width * ratio;
        const lh = logoImage.value.height * ratio;
        const lx = form.text_align === 'left' ? 72 : (size - lw) / 2;
        const ly = form.layout_style === 'double_banner' ? bw + (110 - lh) / 2 : 68;
        ctx.drawImage(logoImage.value, lx, ly, lw, lh);
    }

    // 3. Typography & Text Placement
    ctx.save();
    ctx.textAlign = form.text_align === 'left' ? 'left' : 'center';
    const anchorX = form.text_align === 'left' ? 76 : size / 2;
    const baseY = form.layout_style === 'polaroid' ? size - 140 : size - bw - 102;

    const italicPrefix = fontSpec.italic ? 'italic ' : '';
    ctx.fillStyle = textColor;
    ctx.font = `${italicPrefix}700 50px ${fontSpec.font}`;
    ctx.shadowColor = 'rgba(0, 0, 0, 0.25)';
    ctx.shadowBlur = 8;
    ctx.fillText((form.headline || '').trim(), anchorX, baseY, size - 140);

    const metaParts = [(form.date_label || '').trim(), (form.sub_label || '').trim()].filter(Boolean);
    if (metaParts.length) {
        ctx.shadowBlur = 0;
        ctx.fillStyle = accent;
        ctx.font = `500 28px ${fontSpec.font}`;
        ctx.fillText(metaParts.join('  •  '), anchorX, baseY + 48, size - 140);
    }
    ctx.restore();
}

function onOverlayPicked(e) {
    const file = e.target.files?.[0] ?? null;
    form.overlay = file;
    if (customPngPreviewUrl.value) {
        URL.revokeObjectURL(customPngPreviewUrl.value);
        customPngPreviewUrl.value = '';
    }
    if (file) {
        customPngPreviewUrl.value = URL.createObjectURL(file);
    }
}

function onLogoPicked(e) {
    const file = e.target.files?.[0];
    if (!file) {
        return;
    }
    logoPreviewName.value = file.name;
    const reader = new FileReader();
    reader.onload = () => {
        const img = new Image();
        img.onload = () => {
            logoImage.value = img;
            renderStudioCanvas();
        };
        img.src = String(reader.result);
    };
    reader.readAsDataURL(file);
}

function clearLogo() {
    logoImage.value = null;
    logoPreviewName.value = '';
    renderStudioCanvas();
}

function onSamplePhotoPicked(e) {
    const file = e.target.files?.[0];
    if (!file) {
        return;
    }
    if (customSamplePhotoUrl.value) {
        URL.revokeObjectURL(customSamplePhotoUrl.value);
    }
    customSamplePhotoUrl.value = URL.createObjectURL(file);
    samplePhotoChoice.value = 'custom';
}

function startEditing(template) {
    editingTemplateId.value = template.id;
    const cfg = template.config || {};
    form.name = template.name;
    form.description = template.description || '';
    form.mode = cfg.mode || 'studio';
    form.layout_style = cfg.layout_style || 'classic_border';
    form.headline = cfg.headline ?? props.event.title;
    form.date_label = cfg.date_label ?? '';
    form.sub_label = cfg.sub_label ?? '';
    form.primary_color = cfg.primary_color || '#b45309';
    form.accent_color = cfg.accent_color || '#fef3c7';
    form.text_color = cfg.text_color || '#ffffff';
    form.typography = cfg.typography || 'serif';
    form.text_align = cfg.text_align || 'center';
    form.border_width = Number(cfg.border_width ?? 22);
    form.banner_opacity = Number(cfg.banner_opacity ?? 88);
    form.show_ornaments = cfg.show_ornaments !== undefined ? Boolean(cfg.show_ornaments) : true;
    form.is_published = Boolean(template.is_published);
    form.is_default = Boolean(template.is_default);
    form.overlay = null;
    nextTick(renderStudioCanvas);
}

function cancelEditing() {
    editingTemplateId.value = null;
    form.reset('name', 'description', 'overlay');
    form.mode = 'studio';
    form.headline = props.event.title;
    form.date_label = props.event.event_date || '';
    form.sub_label = props.event.venue_name || '';
    nextTick(renderStudioCanvas);
}

function submit() {
    const endpoint = editingTemplateId.value
        ? `/events/${props.event.id}/templates/${editingTemplateId.value}`
        : `/events/${props.event.id}/templates`;

    if (form.mode === 'studio' && previewCanvasRef.value) {
        previewCanvasRef.value.toBlob((blob) => {
            if (blob) {
                form.overlay = new File([blob], 'twibbon-overlay.png', { type: 'image/png' });
            }
            form.post(endpoint, {
                forceFormData: true,
                onSuccess: () => cancelEditing(),
            });
        }, 'image/png');
        return;
    }

    form.post(endpoint, {
        forceFormData: true,
        onSuccess: () => cancelEditing(),
    });
}

function toggleRequireFrame() {
    const nextValue = !requireFrame.value;
    requireFrame.value = nextValue;
    router.patch(`/events/${props.event.id}/templates/frame-policy`, {
        require_frame: nextValue,
    }, { preserveScroll: true });
}

function togglePublish(template) {
    router.patch(`/events/${props.event.id}/templates/${template.id}/publish`, {
        is_published: !template.is_published,
    }, { preserveScroll: true });
}

function setDefault(template) {
    router.patch(`/events/${props.event.id}/templates/${template.id}/default`, {}, { preserveScroll: true });
}

function removeTemplate(template) {
    if (editingTemplateId.value === template.id) {
        cancelEditing();
    }
    router.delete(`/events/${props.event.id}/templates/${template.id}`, { preserveScroll: true });
}

watch(
    () => [
        form.mode,
        form.layout_style,
        form.headline,
        form.date_label,
        form.sub_label,
        form.primary_color,
        form.accent_color,
        form.text_color,
        form.typography,
        form.text_align,
        form.border_width,
        form.banner_opacity,
        form.show_ornaments,
    ],
    () => nextTick(renderStudioCanvas),
);

onMounted(() => {
    renderStudioCanvas();
});
</script>

<template>
    <Head :title="`Twibbon Studio — ${event.title}`" />
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950">Twibbon / Frame Studio</h1>
                <p class="mt-1 text-sm text-stone-600">
                    Customize frame layouts, typography, colors, and event logo for <strong>{{ event.title }}</strong>.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <button
                    v-if="canUpdate"
                    type="button"
                    role="switch"
                    :aria-checked="requireFrame"
                    @click="toggleRequireFrame"
                    class="min-h-10 inline-flex items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-semibold transition"
                    :class="requireFrame ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-300 bg-white text-stone-700'"
                >
                    <span>{{ requireFrame ? 'Frame Required for Guests' : 'Frame Optional for Guests' }}</span>
                </button>
                <Link :href="`/events/${event.id}`" class="text-sm font-medium text-stone-700 hover:underline">
                    Back to event
                </Link>
            </div>
        </div>

        <div v-if="canUpdate" class="mt-8 grid gap-8 lg:grid-cols-12">
            <!-- Left: Customizer Controls -->
            <section class="rounded-2xl border border-stone-200 bg-white p-6 lg:col-span-7 space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 pb-4">
                    <h2 class="text-base font-semibold text-stone-900">
                        {{ editingTemplateId ? 'Customize Existing Template' : 'Frame Customizer' }}
                    </h2>

                    <div class="inline-flex rounded-xl border border-stone-200 bg-stone-50 p-1">
                        <button
                            type="button"
                            @click="form.mode = 'studio'"
                            class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                            :class="form.mode === 'studio' ? 'bg-white text-stone-900 shadow-xs' : 'text-stone-600'"
                        >
                            Studio Designer
                        </button>
                        <button
                            type="button"
                            @click="form.mode = 'upload'"
                            class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                            :class="form.mode === 'upload' ? 'bg-white text-stone-900 shadow-xs' : 'text-stone-600'"
                        >
                            Upload PNG
                        </button>
                    </div>
                </div>

                <form @submit.prevent="submit" class="space-y-5">
                    <div>
                        <label for="tpl-name" class="block text-sm font-medium text-stone-800">Template name</label>
                        <input
                            id="tpl-name"
                            v-model="form.name"
                            type="text"
                            placeholder="e.g. Gold Reception Frame"
                            required
                            class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 px-3 py-2 text-base"
                        >
                        <p v-if="form.errors.name" role="alert" class="mt-1 text-xs text-rose-700">{{ form.errors.name }}</p>
                    </div>

                    <template v-if="form.mode === 'upload'">
                        <div>
                            <label for="tpl-overlay" class="block text-sm font-medium text-stone-800">
                                Transparent PNG overlay (1080×1080 recommended)
                            </label>
                            <input
                                id="tpl-overlay"
                                type="file"
                                accept="image/png"
                                @change="onOverlayPicked"
                                class="mt-1.5 block w-full text-sm text-stone-700"
                            >
                            <p v-if="form.errors.overlay" role="alert" class="mt-1 text-xs text-rose-700">{{ form.errors.overlay }}</p>
                        </div>
                    </template>

                    <template v-else>
                        <!-- Layout Preset Selector -->
                        <fieldset>
                            <legend class="block text-sm font-medium text-stone-800">Layout style</legend>
                            <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                                <button
                                    v-for="preset in layoutPresets"
                                    :key="preset.id"
                                    type="button"
                                    @click="form.layout_style = preset.id"
                                    class="min-h-10 rounded-xl border px-3 py-2 text-xs font-semibold transition"
                                    :class="form.layout_style === preset.id
                                        ? 'border-amber-700 bg-amber-50 text-amber-900'
                                        : 'border-stone-200 bg-white text-stone-700 hover:bg-stone-50'"
                                >
                                    {{ preset.label }}
                                </button>
                            </div>
                        </fieldset>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="tpl-headline" class="block text-sm font-medium text-stone-800">Couple / Event Headline</label>
                                <input
                                    id="tpl-headline"
                                    v-model="form.headline"
                                    type="text"
                                    maxlength="80"
                                    class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 px-3 py-2 text-base"
                                >
                            </div>
                            <div>
                                <label for="tpl-date" class="block text-sm font-medium text-stone-800">Date label</label>
                                <input
                                    id="tpl-date"
                                    v-model="form.date_label"
                                    type="text"
                                    maxlength="60"
                                    class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 px-3 py-2 text-base"
                                >
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="tpl-sub" class="block text-sm font-medium text-stone-800">Venue / Hashtag</label>
                                <input
                                    id="tpl-sub"
                                    v-model="form.sub_label"
                                    type="text"
                                    maxlength="80"
                                    placeholder="#AyuDimas2026"
                                    class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 px-3 py-2 text-base"
                                >
                            </div>
                            <div>
                                <label for="tpl-logo" class="block text-sm font-medium text-stone-800">Event logo / monogram (optional)</label>
                                <div class="mt-1 flex items-center gap-2">
                                    <input
                                        id="tpl-logo"
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp,image/svg+xml"
                                        @change="onLogoPicked"
                                        class="block w-full text-xs text-stone-700"
                                    >
                                    <button
                                        v-if="logoImage"
                                        type="button"
                                        @click="clearLogo"
                                        class="shrink-0 rounded-lg border border-stone-300 px-2 py-1 text-xs font-medium text-stone-700"
                                    >
                                        Clear
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="tpl-font" class="block text-sm font-medium text-stone-800">Typography</label>
                                <select
                                    id="tpl-font"
                                    v-model="form.typography"
                                    class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-base"
                                >
                                    <option v-for="t in typographyOptions" :key="t.id" :value="t.id">{{ t.label }}</option>
                                </select>
                            </div>
                            <div>
                                <span class="block text-sm font-medium text-stone-800">Text alignment</span>
                                <div class="mt-1 grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        @click="form.text_align = 'center'"
                                        class="min-h-11 rounded-xl border text-xs font-semibold"
                                        :class="form.text_align === 'center' ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-300 text-stone-700'"
                                    >
                                        Centered
                                    </button>
                                    <button
                                        type="button"
                                        @click="form.text_align = 'left'"
                                        class="min-h-11 rounded-xl border text-xs font-semibold"
                                        :class="form.text_align === 'left' ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-300 text-stone-700'"
                                    >
                                        Left Aligned
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-4">
                            <div>
                                <label for="tpl-primary" class="block text-xs font-medium text-stone-700">Frame / Ribbon</label>
                                <input id="tpl-primary" v-model="form.primary_color" type="color" class="mt-1 h-11 w-full cursor-pointer rounded-xl border border-stone-300 p-1">
                            </div>
                            <div>
                                <label for="tpl-accent" class="block text-xs font-medium text-stone-700">Accent / Ornaments</label>
                                <input id="tpl-accent" v-model="form.accent_color" type="color" class="mt-1 h-11 w-full cursor-pointer rounded-xl border border-stone-300 p-1">
                            </div>
                            <div>
                                <label for="tpl-text-color" class="block text-xs font-medium text-stone-700">Headline Text</label>
                                <input id="tpl-text-color" v-model="form.text_color" type="color" class="mt-1 h-11 w-full cursor-pointer rounded-xl border border-stone-300 p-1">
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="tpl-border-w" class="flex justify-between text-xs font-medium text-stone-700">
                                    <span>Border thickness</span>
                                    <span>{{ form.border_width }}px</span>
                                </label>
                                <input id="tpl-border-w" v-model.number="form.border_width" type="range" min="0" max="48" class="mt-2 w-full accent-amber-700">
                            </div>
                            <div>
                                <label for="tpl-opacity" class="flex justify-between text-xs font-medium text-stone-700">
                                    <span>Ribbon opacity</span>
                                    <span>{{ form.banner_opacity }}%</span>
                                </label>
                                <input id="tpl-opacity" v-model.number="form.banner_opacity" type="range" min="25" max="100" class="mt-2 w-full accent-amber-700">
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <input id="tpl-ornaments" v-model="form.show_ornaments" type="checkbox" class="h-4 w-4 accent-amber-700">
                            <label for="tpl-ornaments" class="text-sm text-stone-800">Show decorative corner ornaments</label>
                        </div>
                    </template>

                    <div class="grid gap-2 border-t border-stone-100 pt-3 sm:grid-cols-2">
                        <div class="flex items-center gap-2">
                            <input id="tpl-pub" v-model="form.is_published" type="checkbox" class="h-4 w-4 accent-amber-700">
                            <label for="tpl-pub" class="text-sm text-stone-800">Publish to guests</label>
                        </div>
                        <div class="flex items-center gap-2">
                            <input id="tpl-def" v-model="form.is_default" type="checkbox" class="h-4 w-4 accent-amber-700">
                            <label for="tpl-def" class="text-sm text-stone-800">Set as default frame</label>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="min-h-11 flex-1 rounded-xl bg-amber-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-amber-800 disabled:opacity-60"
                        >
                            {{ form.processing ? 'Saving...' : (editingTemplateId ? 'Save Customizations' : 'Create Template') }}
                        </button>
                        <button
                            v-if="editingTemplateId"
                            type="button"
                            @click="cancelEditing"
                            class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 py-2.5 text-sm font-semibold text-stone-700 hover:bg-stone-100"
                        >
                            Cancel Edit
                        </button>
                    </div>
                </form>
            </section>

            <!-- Right: Live Interactive Preview -->
            <section class="rounded-2xl border border-stone-200 bg-white p-6 lg:col-span-5 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-base font-semibold text-stone-900">Live Frame Preview</h2>
                    <label for="sample-photo-upload" class="cursor-pointer text-xs font-semibold text-amber-800 hover:underline">
                        Test with your photo
                    </label>
                    <input id="sample-photo-upload" type="file" accept="image/*" class="visually-hidden" @change="onSamplePhotoPicked">
                </div>

                <div class="relative aspect-square w-full overflow-hidden rounded-2xl border border-stone-200 bg-stone-900">
                    <img
                        v-if="samplePhotoChoice === 'custom' && customSamplePhotoUrl"
                        :src="customSamplePhotoUrl"
                        alt="Custom sample preview"
                        class="h-full w-full object-cover"
                    >
                    <div
                        v-else
                        class="flex h-full w-full flex-col items-center justify-center p-6 text-center text-white"
                        :style="{ background: sampleBackgrounds[samplePhotoChoice] }"
                    >
                        <div class="h-24 w-24 rounded-full bg-white/25 backdrop-blur-xs mb-3 flex items-center justify-center text-2xl font-serif">
                            ♡
                        </div>
                        <p class="text-sm font-medium text-white/90">Sample Guest Photo</p>
                    </div>

                    <canvas
                        v-show="form.mode === 'studio'"
                        ref="previewCanvasRef"
                        class="pointer-events-none absolute inset-0 h-full w-full object-contain"
                    ></canvas>

                    <img
                        v-if="form.mode === 'upload' && customPngPreviewUrl"
                        :src="customPngPreviewUrl"
                        alt="Uploaded PNG frame preview"
                        class="pointer-events-none absolute inset-0 h-full w-full object-contain"
                    >
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs text-stone-500">Backdrop:</span>
                    <button
                        type="button"
                        @click="samplePhotoChoice = 'romantic'"
                        class="rounded-full border px-2.5 py-1 text-xs font-medium"
                        :class="samplePhotoChoice === 'romantic' ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-200 text-stone-700'"
                    >
                        Warm Sunset
                    </button>
                    <button
                        type="button"
                        @click="samplePhotoChoice = 'garden'"
                        class="rounded-full border px-2.5 py-1 text-xs font-medium"
                        :class="samplePhotoChoice === 'garden' ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-200 text-stone-700'"
                    >
                        Garden Day
                    </button>
                    <button
                        type="button"
                        @click="samplePhotoChoice = 'evening'"
                        class="rounded-full border px-2.5 py-1 text-xs font-medium"
                        :class="samplePhotoChoice === 'evening' ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-200 text-stone-700'"
                    >
                        Evening Gold
                    </button>
                </div>
            </section>
        </div>

        <!-- Existing Event Templates -->
        <section class="mt-10 space-y-4">
            <h2 class="text-base font-semibold text-stone-900">Saved Event Templates ({{ templates.length }})</h2>
            <div v-if="templates.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <article
                    v-for="template in templates"
                    :key="template.id"
                    class="rounded-2xl border border-stone-200 bg-white p-4 space-y-3"
                >
                    <div class="relative aspect-square overflow-hidden rounded-xl bg-linear-to-br from-stone-200 via-amber-50 to-stone-300">
                        <div class="absolute inset-0 flex items-center justify-center text-xs font-medium text-stone-500">
                            Sample Photo
                        </div>
                        <img :src="template.overlay_url" :alt="`${template.name} overlay`" class="relative h-full w-full object-cover">
                    </div>

                    <div>
                        <h3 class="font-semibold text-stone-900">{{ template.name }}</h3>
                        <p class="text-xs text-stone-500">
                            {{ template.is_published ? 'Published' : 'Draft' }}
                            <span v-if="template.is_default"> · Default</span>
                        </p>
                    </div>

                    <div v-if="canUpdate" class="flex flex-wrap gap-1.5">
                        <button
                            type="button"
                            @click="startEditing(template)"
                            class="min-h-8 rounded-lg bg-stone-900 px-2.5 py-1 text-xs font-semibold text-white hover:bg-stone-800"
                        >
                            Customize
                        </button>
                        <button
                            type="button"
                            @click="togglePublish(template)"
                            class="min-h-8 rounded-lg border border-stone-300 px-2.5 py-1 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                        >
                            {{ template.is_published ? 'Unpublish' : 'Publish' }}
                        </button>
                        <button
                            v-if="!template.is_default"
                            type="button"
                            @click="setDefault(template)"
                            class="min-h-8 rounded-lg border border-amber-300 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                        >
                            Set Default
                        </button>
                        <button
                            type="button"
                            @click="removeTemplate(template)"
                            class="min-h-8 rounded-lg border border-rose-200 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50"
                        >
                            Delete
                        </button>
                    </div>
                </article>
            </div>
            <p v-else class="rounded-2xl border border-dashed border-stone-300 bg-white p-8 text-center text-sm text-stone-500">
                No templates created yet. Use the Frame Customizer above to design your first twibbon.
            </p>
        </section>
    </AppLayout>
</template>
