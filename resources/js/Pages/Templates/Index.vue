<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    event: { type: Object, required: true },
    tenantWatermark: { type: Object, default: () => ({ has_image: false, image_url: null, enabled: false, position: 'bottom-right', tagline: '' }) },
    templates: { type: Array, default: () => [] },
    canUpdate: { type: Boolean, default: false },
});

const editingTemplateId = ref(null);
const requireFrame = ref(props.event.require_frame);
const activeStudioTab = ref('layout');
const previewCanvasRef = ref(null);
const customPngPreviewUrl = ref('');
const samplePhotoChoice = ref('romantic');
const customSamplePhotoUrl = ref('');
const logoImage = ref(null);

const aspectRatioOptions = [
    { id: '1:1', label: '1:1 Square', w: 1080, h: 1080 },
    { id: '4:5', label: '4:5 Portrait', w: 1080, h: 1350 },
    { id: '9:16', label: '9:16 Story', w: 1080, h: 1920 },
    { id: '4:3', label: '4:3 Landscape', w: 1440, h: 1080 },
];

const layoutPresets = [
    { id: 'classic_border', label: 'Classic Border' },
    { id: 'polaroid', label: 'Polaroid Card' },
    { id: 'circle_cutout', label: 'Circle Cutout' },
    { id: 'arch_cutout', label: 'Wedding Arch' },
    { id: 'ribbon_bottom', label: 'Bottom Ribbon' },
    { id: 'double_banner', label: 'Top & Bottom' },
    { id: 'gradient_glow', label: 'Soft Vignette' },
    { id: 'floral_wreath', label: 'Botanical Frame' },
    { id: 'magazine_cover', label: 'Editorial Cover' },
    { id: 'minimal_corners', label: 'Minimal Corners' },
];

const colorPalettes = [
    { name: 'Champagne Gold', primary: '#b45309', secondary: '#78350f', accent: '#fef3c7', text: '#ffffff' },
    { name: 'Sage Botanical', primary: '#166534', secondary: '#064e3b', accent: '#dcfce7', text: '#ffffff' },
    { name: 'Dusty Rose', primary: '#9f1239', secondary: '#881337', accent: '#ffe4e6', text: '#ffffff' },
    { name: 'Midnight Navy', primary: '#1e3a8a', secondary: '#0f172a', accent: '#dbeafe', text: '#ffffff' },
    { name: 'Classic Ivory', primary: '#f5f5f4', secondary: '#d6d3d1', accent: '#b45309', text: '#1c1917' },
];

const typographyOptions = [
    { id: 'serif', label: 'Elegant Serif', font: 'Georgia, "Times New Roman", serif' },
    { id: 'sans', label: 'Modern Sans', font: '"Instrument Sans", ui-sans-serif, system-ui, sans-serif' },
    { id: 'script', label: 'Romantic Script', font: '"Brush Script MT", "Apple Chancery", Georgia, serif', italic: true },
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
    aspect_ratio: '1:1',
    layout_style: 'classic_border',
    badge_label: 'THE WEDDING OF',
    headline: props.event.title,
    date_label: props.event.event_date || '',
    sub_label: props.event.venue_name || '',
    primary_color: props.event.branding?.primary_color || '#b45309',
    secondary_color: '#78350f',
    use_gradient: false,
    accent_color: props.event.branding?.accent_color || '#fef3c7',
    text_color: '#ffffff',
    typography: 'serif',
    text_align: 'center',
    text_position: 'bottom',
    headline_size: 48,
    sub_size: 26,
    text_offset_y: 0,
    letter_spacing: 'normal',
    text_shadow: true,
    banner_style: 'solid',
    border_width: 22,
    corner_radius: 0,
    banner_opacity: 88,
    show_ornaments: true,
    logo_position: 'top_center',
    logo_size: 100,
    watermark_slot: props.tenantWatermark?.enabled ? (props.tenantWatermark.position || 'bottom-right') : 'none',
    watermark_label: props.tenantWatermark?.tagline || '',
    is_published: true,
    is_default: props.templates.length === 0,
    overlay: null,
});

const currentRatio = computed(() => aspectRatioOptions.find((r) => r.id === form.aspect_ratio) ?? aspectRatioOptions[0]);
const selectedFontSpec = computed(() => typographyOptions.find((t) => t.id === form.typography) ?? typographyOptions[0]);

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

function makeFillStyle(ctx, x1, y1, x2, y2, alpha = 1) {
    const c1 = hexToRgba(form.primary_color, alpha);
    if (!form.use_gradient) {
        return c1;
    }
    const grad = ctx.createLinearGradient(x1, y1, x2, y2);
    grad.addColorStop(0, c1);
    grad.addColorStop(1, hexToRgba(form.secondary_color || '#78350f', alpha));
    return grad;
}

function drawRoundedRectPath(ctx, x, y, w, h, r) {
    const radius = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.lineTo(x + w - radius, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + radius);
    ctx.lineTo(x + w, y + h - radius);
    ctx.quadraticCurveTo(x + w, y + h, x + w - radius, y + h);
    ctx.lineTo(x + radius, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - radius);
    ctx.lineTo(x, y + radius);
    ctx.quadraticCurveTo(x, y, x + radius, y);
    ctx.closePath();
}

function drawCornerOrnaments(ctx, w, h, inset, color) {
    ctx.save();
    ctx.strokeStyle = color;
    ctx.lineWidth = 6;
    const arm = 72;
    const corners = [
        [inset, inset, 1, 1],
        [w - inset, inset, -1, 1],
        [inset, h - inset, 1, -1],
        [w - inset, h - inset, -1, -1],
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

function drawFloralCorners(ctx, w, h, inset, accent, primary) {
    ctx.save();
    const corners = [
        [inset, inset, 1, 1],
        [w - inset, inset, -1, 1],
        [inset, h - inset, 1, -1],
        [w - inset, h - inset, -1, -1],
    ];
    for (const [cx, cy, dx, dy] of corners) {
        for (let i = 0; i < 4; i++) {
            ctx.save();
            ctx.translate(cx + dx * (22 + i * 24), cy + dy * (16 + (3 - i) * 14));
            ctx.rotate((i - 1.5) * 0.35);
            ctx.fillStyle = i % 2 === 0 ? accent : hexToRgba(primary, 0.9);
            ctx.beginPath();
            ctx.ellipse(0, 0, 22, 9, 0, 0, Math.PI * 2);
            ctx.fill();
            ctx.restore();
        }
    }
    ctx.restore();
}

function punchWindowCutout(ctx, w, h, x, y, ww, wh, radius) {
    ctx.save();
    ctx.globalCompositeOperation = 'destination-out';
    drawRoundedRectPath(ctx, x, y, ww, wh, radius);
    ctx.fill();
    ctx.restore();
}

function renderStudioCanvas() {
    const canvas = previewCanvasRef.value;
    if (!canvas || form.mode !== 'studio') {
        return;
    }

    const w = currentRatio.value.w;
    const h = currentRatio.value.h;
    if (canvas.width !== w || canvas.height !== h) {
        canvas.width = w;
        canvas.height = h;
    }

    const ctx = canvas.getContext('2d');
    ctx.clearRect(0, 0, w, h);

    const bw = Number(form.border_width || 0);
    const radius = Number(form.corner_radius || 0);
    const opacity = Math.max(0.2, Math.min(1, Number(form.banner_opacity || 88) / 100));
    const accent = form.accent_color || '#fef3c7';
    const textColor = form.text_color || '#ffffff';
    const fontSpec = selectedFontSpec.value;

    // 1. Frame geometry per layout style
    if (form.layout_style === 'circle_cutout') {
        ctx.fillStyle = makeFillStyle(ctx, 0, 0, w, h, opacity);
        ctx.fillRect(0, 0, w, h);

        const cx = w / 2;
        const cy = form.text_position === 'top' ? h * 0.56 : h * 0.44;
        const rad = Math.min(w, h) * 0.36;

        ctx.save();
        ctx.globalCompositeOperation = 'destination-out';
        ctx.beginPath();
        ctx.arc(cx, cy, rad, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();

        ctx.strokeStyle = accent;
        ctx.lineWidth = Math.max(4, Math.round(bw / 2));
        ctx.beginPath();
        ctx.arc(cx, cy, rad + 6, 0, Math.PI * 2);
        ctx.stroke();

        ctx.lineWidth = 3;
        ctx.beginPath();
        ctx.arc(cx, cy, rad + 20, 0, Math.PI * 2);
        ctx.stroke();
    } else if (form.layout_style === 'arch_cutout') {
        ctx.fillStyle = makeFillStyle(ctx, 0, 0, w, h, opacity);
        ctx.fillRect(0, 0, w, h);

        const padX = Math.max(70, bw + 50);
        const topY = 90;
        const botY = h - 240;
        const archW = w - padX * 2;
        const archR = archW / 2;

        ctx.save();
        ctx.globalCompositeOperation = 'destination-out';
        ctx.beginPath();
        ctx.arc(w / 2, topY + archR, archR, Math.PI, 0);
        ctx.lineTo(w - padX, botY);
        ctx.lineTo(padX, botY);
        ctx.closePath();
        ctx.fill();
        ctx.restore();

        ctx.strokeStyle = accent;
        ctx.lineWidth = 6;
        ctx.beginPath();
        ctx.arc(w / 2, topY + archR, archR + 8, Math.PI, 0);
        ctx.lineTo(w - padX + 8, botY + 8);
        ctx.lineTo(padX - 8, botY + 8);
        ctx.closePath();
        ctx.stroke();
    } else if (form.layout_style === 'polaroid') {
        const pad = Math.max(36, bw + 18);
        const bot = 240;
        ctx.fillStyle = makeFillStyle(ctx, 0, 0, w, h, opacity);
        ctx.fillRect(0, 0, w, h);
        punchWindowCutout(ctx, w, h, pad, pad, w - pad * 2, h - pad - bot, radius);

        ctx.strokeStyle = accent;
        ctx.lineWidth = 4;
        drawRoundedRectPath(ctx, pad, pad, w - pad * 2, h - pad - bot, radius);
        ctx.stroke();
    } else if (form.layout_style === 'gradient_glow') {
        const grad = ctx.createRadialGradient(w / 2, h / 2, Math.min(w, h) * 0.28, w / 2, h / 2, Math.max(w, h) * 0.72);
        grad.addColorStop(0, 'rgba(0,0,0,0)');
        grad.addColorStop(1, hexToRgba(form.primary_color, opacity));
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, w, h);
    } else if (form.layout_style === 'magazine_cover') {
        if (bw > 0) {
            ctx.strokeStyle = makeFillStyle(ctx, 0, 0, w, h, opacity);
            ctx.lineWidth = bw;
            ctx.strokeRect(bw / 2, bw / 2, w - bw, h - bw);
        }
        ctx.fillStyle = makeFillStyle(ctx, 0, 0, w, 170, opacity * 0.88);
        ctx.fillRect(bw, bw, w - bw * 2, 130);
        ctx.fillStyle = makeFillStyle(ctx, 0, h - 180, w, h, opacity);
        ctx.fillRect(bw, h - bw - 170, w - bw * 2, 170);
    } else {
        // classic_border, ribbon_bottom, double_banner, floral_wreath, minimal_corners
        if (bw > 0 && form.layout_style !== 'ribbon_bottom') {
            ctx.fillStyle = makeFillStyle(ctx, 0, 0, w, h, opacity);
            ctx.fillRect(0, 0, w, h);
            punchWindowCutout(ctx, w, h, bw, bw, w - bw * 2, h - bw * 2, radius);
        }

        if (form.layout_style === 'classic_border' || form.layout_style === 'floral_wreath') {
            const inner = bw + 18;
            ctx.strokeStyle = accent;
            ctx.lineWidth = 4;
            drawRoundedRectPath(ctx, inner, inner, w - inner * 2, h - inner * 2, Math.max(0, radius - 6));
            ctx.stroke();
        }

        // Banner backdrop
        if (form.banner_style !== 'none') {
            const barH = 190;
            const barY = form.text_position === 'top' ? bw : h - bw - barH;
            if (form.banner_style === 'gradient') {
                const grad = ctx.createLinearGradient(0, barY - 40, 0, barY + barH);
                if (form.text_position === 'top') {
                    grad.addColorStop(0, hexToRgba(form.primary_color, opacity));
                    grad.addColorStop(1, hexToRgba(form.primary_color, 0));
                } else {
                    grad.addColorStop(0, hexToRgba(form.primary_color, 0));
                    grad.addColorStop(0.35, hexToRgba(form.primary_color, opacity * 0.9));
                    grad.addColorStop(1, hexToRgba(form.primary_color, opacity));
                }
                ctx.fillStyle = grad;
                ctx.fillRect(bw, barY, w - bw * 2, barH);
            } else if (form.banner_style === 'pill') {
                ctx.fillStyle = makeFillStyle(ctx, 64, barY + 22, w - 64, barY + barH - 18, opacity);
                drawRoundedRectPath(ctx, 64, barY + 24, w - 128, barH - 44, 36);
                ctx.fill();
                ctx.strokeStyle = accent;
                ctx.lineWidth = 2;
                ctx.stroke();
            } else {
                ctx.fillStyle = makeFillStyle(ctx, bw, barY, w - bw, barY + barH, opacity);
                ctx.fillRect(bw, barY, w - bw * 2, barH);
            }

            if (form.layout_style === 'double_banner' || form.text_position === 'split') {
                ctx.fillStyle = makeFillStyle(ctx, bw, bw, w - bw, bw + 115, opacity);
                ctx.fillRect(bw, bw, w - bw * 2, 115);
            }
        }
    }

    if (form.layout_style === 'floral_wreath') {
        drawFloralCorners(ctx, w, h, Math.max(40, bw + 28), accent, form.primary_color);
    }

    if (form.show_ornaments) {
        drawCornerOrnaments(ctx, w, h, Math.max(36, bw + 34), accent);
    }

    // 2. Optional Event Logo
    if (logoImage.value) {
        const maxLogo = Number(form.logo_size || 100);
        const ratio = Math.min(maxLogo / logoImage.value.width, maxLogo / logoImage.value.height, 1);
        const lw = logoImage.value.width * ratio;
        const lh = logoImage.value.height * ratio;
        let lx = (w - lw) / 2;
        let ly = bw + 44;

        if (form.logo_position === 'top_left') {
            lx = bw + 54;
        } else if (form.logo_position === 'top_right') {
            lx = w - bw - 54 - lw;
        } else if (form.logo_position === 'above_text') {
            ly = h - bw - 210 - lh;
        }
        ctx.drawImage(logoImage.value, lx, ly, lw, lh);
    }

    // 3. Typography & Text Placement
    ctx.save();
    ctx.textAlign = form.text_align;
    const anchorX = form.text_align === 'left' ? bw + 64 : form.text_align === 'right' ? w - bw - 64 : w / 2;
    const headSize = Number(form.headline_size || 48);
    const subSize = Number(form.sub_size || 26);
    const offsetY = Number(form.text_offset_y || 0);

    const spacing = form.letter_spacing === 'extra_wide' ? '6px' : form.letter_spacing === 'wide' ? '3px' : '0px';
    if ('letterSpacing' in ctx) {
        ctx.letterSpacing = spacing;
    }

    const baseBottomY = (form.layout_style === 'polaroid' ? h - 135 : h - bw - 102) + offsetY;
    const baseTopY = bw + 72 + offsetY;

    // Badge / Eyebrow (shown at top when split/magazine/double_banner, or right above headline)
    if ((form.badge_label || '').trim()) {
        ctx.fillStyle = accent;
        ctx.font = `600 ${Math.max(16, Math.round(subSize * 0.78))}px ${fontSpec.font}`;
        const badgeY = (form.text_position === 'split' || form.layout_style === 'magazine_cover' || form.layout_style === 'double_banner')
            ? baseTopY
            : (form.text_position === 'top' ? baseTopY - 34 : baseBottomY - headSize - 4);
        ctx.fillText(form.badge_label.trim().toUpperCase(), anchorX, badgeY, w - 140);
    }

    const mainY = form.text_position === 'top' ? baseTopY + 26 : baseBottomY;
    const italicPrefix = fontSpec.italic ? 'italic ' : '';
    ctx.fillStyle = textColor;
    ctx.font = `${italicPrefix}700 ${headSize}px ${fontSpec.font}`;
    if (form.text_shadow) {
        ctx.shadowColor = 'rgba(0, 0, 0, 0.35)';
        ctx.shadowBlur = 10;
    }
    ctx.fillText((form.headline || '').trim(), anchorX, mainY, w - 140);

    const metaParts = [(form.date_label || '').trim(), (form.sub_label || '').trim()].filter(Boolean);
    if (metaParts.length) {
        ctx.shadowBlur = 0;
        ctx.fillStyle = accent;
        ctx.font = `500 ${subSize}px ${fontSpec.font}`;
        ctx.fillText(metaParts.join('  •  '), anchorX, mainY + Math.round(subSize * 1.65), w - 140);
    }
    ctx.restore();

    // 4. Optional Reserved WO Marketing Watermark Slot
    if (form.watermark_slot && form.watermark_slot !== 'none') {
        ctx.save();
        const slotW = Math.round(w * 0.24);
        const slotH = 64;
        const pad = bw + 28;
        let sx = w - pad - slotW;
        let sy = h - pad - slotH;

        if (form.watermark_slot === 'bottom-left') {
            sx = pad;
        } else if (form.watermark_slot === 'top-right') {
            sy = pad;
        } else if (form.watermark_slot === 'top-left') {
            sx = pad;
            sy = pad;
        } else if (form.watermark_slot === 'bottom-center') {
            sx = Math.round((w - slotW) / 2);
            sy = h - pad - slotH;
        }

        ctx.fillStyle = 'rgba(20, 20, 20, 0.38)';
        ctx.strokeStyle = hexToRgba(accent, 0.55);
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.roundRect(sx, sy, slotW, slotH, 14);
        ctx.fill();
        ctx.stroke();

        const label = (form.watermark_label || '').trim();
        if (label) {
            ctx.fillStyle = '#ffffff';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.font = '600 18px system-ui, -apple-system, sans-serif';
            ctx.fillText(label, sx + slotW / 2, sy + slotH / 2, slotW - 20);
        } else if (!props.tenantWatermark?.has_image) {
            ctx.fillStyle = 'rgba(255, 255, 255, 0.78)';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.font = '600 16px system-ui, -apple-system, sans-serif';
            ctx.fillText('WO WATERMARK', sx + slotW / 2, sy + slotH / 2, slotW - 20);
        }
        ctx.restore();
    }
}

function applyPalette(palette) {
    form.primary_color = palette.primary;
    form.secondary_color = palette.secondary;
    form.accent_color = palette.accent;
    form.text_color = palette.text;
}

function downloadStudioPng() {
    if (!previewCanvasRef.value) {
        return;
    }
    const url = previewCanvasRef.value.toDataURL('image/png');
    const a = document.createElement('a');
    a.href = url;
    a.download = `${(form.name || 'twibbon-frame').toLowerCase().replace(/[^a-z0-9]+/g, '-')}.png`;
    a.click();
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
    form.aspect_ratio = cfg.aspect_ratio || '1:1';
    form.layout_style = cfg.layout_style || 'classic_border';
    form.badge_label = cfg.badge_label ?? 'THE WEDDING OF';
    form.headline = cfg.headline ?? props.event.title;
    form.date_label = cfg.date_label ?? '';
    form.sub_label = cfg.sub_label ?? '';
    form.primary_color = cfg.primary_color || '#b45309';
    form.secondary_color = cfg.secondary_color || '#78350f';
    form.use_gradient = Boolean(cfg.use_gradient ?? false);
    form.accent_color = cfg.accent_color || '#fef3c7';
    form.text_color = cfg.text_color || '#ffffff';
    form.typography = cfg.typography || 'serif';
    form.text_align = cfg.text_align || 'center';
    form.text_position = cfg.text_position || 'bottom';
    form.headline_size = Number(cfg.headline_size ?? 48);
    form.sub_size = Number(cfg.sub_size ?? 26);
    form.text_offset_y = Number(cfg.text_offset_y ?? 0);
    form.letter_spacing = cfg.letter_spacing || 'normal';
    form.text_shadow = cfg.text_shadow !== undefined ? Boolean(cfg.text_shadow) : true;
    form.banner_style = cfg.banner_style || 'solid';
    form.border_width = Number(cfg.border_width ?? 22);
    form.corner_radius = Number(cfg.corner_radius ?? 0);
    form.banner_opacity = Number(cfg.banner_opacity ?? 88);
    form.show_ornaments = cfg.show_ornaments !== undefined ? Boolean(cfg.show_ornaments) : true;
    form.logo_position = cfg.logo_position || 'top_center';
    form.logo_size = Number(cfg.logo_size ?? 100);
    form.watermark_slot = cfg.watermark_slot || 'none';
    form.watermark_label = cfg.watermark_label || '';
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
        form.mode, form.aspect_ratio, form.layout_style, form.badge_label, form.headline,
        form.date_label, form.sub_label, form.primary_color, form.secondary_color, form.use_gradient,
        form.accent_color, form.text_color, form.typography, form.text_align, form.text_position,
        form.headline_size, form.sub_size, form.text_offset_y, form.letter_spacing, form.text_shadow,
        form.banner_style, form.border_width, form.corner_radius, form.banner_opacity, form.show_ornaments,
        form.logo_position, form.logo_size, form.watermark_slot, form.watermark_label,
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
                    Build custom frames with flexible cutouts, canvas sizes, typography, palettes, and logo for <strong>{{ event.title }}</strong>.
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
                        {{ editingTemplateId ? 'Customize Existing Template' : 'Frame Designer' }}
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
                            placeholder="e.g. Arch Gold Reception"
                            required
                            class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 px-3 py-2 text-base"
                        >
                        <p v-if="form.errors.name" role="alert" class="mt-1 text-xs text-rose-700">{{ form.errors.name }}</p>
                    </div>

                    <template v-if="form.mode === 'upload'">
                        <div>
                            <label for="tpl-overlay" class="block text-sm font-medium text-stone-800">
                                Transparent PNG overlay (Canva / Photoshop export)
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
                        <!-- Studio Sub-tabs -->
                        <div class="flex gap-1 rounded-xl bg-stone-100 p-1">
                            <button
                                type="button"
                                @click="activeStudioTab = 'layout'"
                                class="flex-1 rounded-lg py-2 text-xs font-semibold transition"
                                :class="activeStudioTab === 'layout' ? 'bg-white text-stone-900 shadow-xs' : 'text-stone-600'"
                            >
                                1. Layout & Size
                            </button>
                            <button
                                type="button"
                                @click="activeStudioTab = 'text'"
                                class="flex-1 rounded-lg py-2 text-xs font-semibold transition"
                                :class="activeStudioTab === 'text' ? 'bg-white text-stone-900 shadow-xs' : 'text-stone-600'"
                            >
                                2. Text & Font
                            </button>
                            <button
                                type="button"
                                @click="activeStudioTab = 'style'"
                                class="flex-1 rounded-lg py-2 text-xs font-semibold transition"
                                :class="activeStudioTab === 'style' ? 'bg-white text-stone-900 shadow-xs' : 'text-stone-600'"
                            >
                                3. Colors & Logo
                            </button>
                        </div>

                        <!-- Tab 1: Layout & Size -->
                        <div v-show="activeStudioTab === 'layout'" class="space-y-4">
                            <fieldset>
                                <legend class="block text-xs font-semibold uppercase tracking-wider text-stone-500">Canvas Aspect Ratio</legend>
                                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    <button
                                        v-for="r in aspectRatioOptions"
                                        :key="r.id"
                                        type="button"
                                        @click="form.aspect_ratio = r.id"
                                        class="min-h-10 rounded-xl border px-2 py-1.5 text-xs font-semibold transition"
                                        :class="form.aspect_ratio === r.id ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-200 text-stone-700 hover:bg-stone-50'"
                                    >
                                        {{ r.label }}
                                    </button>
                                </div>
                            </fieldset>

                            <fieldset>
                                <legend class="block text-xs font-semibold uppercase tracking-wider text-stone-500">Frame Preset & Cutout</legend>
                                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                                    <button
                                        v-for="preset in layoutPresets"
                                        :key="preset.id"
                                        type="button"
                                        @click="form.layout_style = preset.id"
                                        class="min-h-10 rounded-xl border px-2.5 py-2 text-xs font-semibold transition"
                                        :class="form.layout_style === preset.id ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-200 text-stone-700 hover:bg-stone-50'"
                                    >
                                        {{ preset.label }}
                                    </button>
                                </div>
                            </fieldset>

                            <div class="grid gap-4 sm:grid-cols-3">
                                <div>
                                    <label for="tpl-bw" class="flex justify-between text-xs font-medium text-stone-700">
                                        <span>Border</span><span>{{ form.border_width }}px</span>
                                    </label>
                                    <input id="tpl-bw" v-model.number="form.border_width" type="range" min="0" max="72" class="mt-2 w-full accent-amber-700">
                                </div>
                                <div>
                                    <label for="tpl-cr" class="flex justify-between text-xs font-medium text-stone-700">
                                        <span>Corner Radius</span><span>{{ form.corner_radius }}px</span>
                                    </label>
                                    <input id="tpl-cr" v-model.number="form.corner_radius" type="range" min="0" max="64" class="mt-2 w-full accent-amber-700">
                                </div>
                                <div>
                                    <label for="tpl-op" class="flex justify-between text-xs font-medium text-stone-700">
                                        <span>Opacity</span><span>{{ form.banner_opacity }}%</span>
                                    </label>
                                    <input id="tpl-op" v-model.number="form.banner_opacity" type="range" min="25" max="100" class="mt-2 w-full accent-amber-700">
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <input id="tpl-ornaments" v-model="form.show_ornaments" type="checkbox" class="h-4 w-4 accent-amber-700">
                                <label for="tpl-ornaments" class="text-sm text-stone-800">Show decorative corner ornaments</label>
                            </div>
                        </div>

                        <!-- Tab 2: Text & Font -->
                        <div v-show="activeStudioTab === 'text'" class="space-y-4">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="tpl-badge" class="block text-xs font-medium text-stone-700">Eyebrow / Badge text</label>
                                    <input id="tpl-badge" v-model="form.badge_label" type="text" maxlength="60" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm">
                                </div>
                                <div>
                                    <label for="tpl-headline" class="block text-xs font-medium text-stone-700">Couple / Event Headline</label>
                                    <input id="tpl-headline" v-model="form.headline" type="text" maxlength="80" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm">
                                </div>
                                <div>
                                    <label for="tpl-date" class="block text-xs font-medium text-stone-700">Date label</label>
                                    <input id="tpl-date" v-model="form.date_label" type="text" maxlength="60" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm">
                                </div>
                                <div>
                                    <label for="tpl-sub" class="block text-xs font-medium text-stone-700">Venue / Hashtag</label>
                                    <input id="tpl-sub" v-model="form.sub_label" type="text" maxlength="80" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 px-3 py-1.5 text-sm">
                                </div>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-3">
                                <div>
                                    <label for="tpl-font" class="block text-xs font-medium text-stone-700">Font Style</label>
                                    <select id="tpl-font" v-model="form.typography" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-2.5 py-1.5 text-sm">
                                        <option v-for="t in typographyOptions" :key="t.id" :value="t.id">{{ t.label }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="tpl-pos" class="block text-xs font-medium text-stone-700">Text Position</label>
                                    <select id="tpl-pos" v-model="form.text_position" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-2.5 py-1.5 text-sm">
                                        <option value="bottom">Bottom</option>
                                        <option value="top">Top</option>
                                        <option value="split">Top Badge + Bottom</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="tpl-bstyle" class="block text-xs font-medium text-stone-700">Banner Style</label>
                                    <select id="tpl-bstyle" v-model="form.banner_style" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-2.5 py-1.5 text-sm">
                                        <option value="solid">Solid Bar</option>
                                        <option value="gradient">Gradient Fade</option>
                                        <option value="pill">Floating Pill</option>
                                        <option value="none">No Bar (Text Only)</option>
                                    </select>
                                </div>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <span class="block text-xs font-medium text-stone-700">Alignment</span>
                                    <div class="mt-1 grid grid-cols-3 gap-1.5">
                                        <button
                                            v-for="al in ['left', 'center', 'right']"
                                            :key="al"
                                            type="button"
                                            @click="form.text_align = al"
                                            class="min-h-9 rounded-lg border text-xs font-semibold capitalize"
                                            :class="form.text_align === al ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-200 text-stone-700'"
                                        >
                                            {{ al }}
                                        </button>
                                    </div>
                                </div>
                                <div>
                                    <label for="tpl-ls" class="block text-xs font-medium text-stone-700">Letter Spacing</label>
                                    <select id="tpl-ls" v-model="form.letter_spacing" class="mt-1 min-h-9 w-full rounded-lg border border-stone-300 bg-white px-2.5 text-xs">
                                        <option value="normal">Normal</option>
                                        <option value="wide">Wide</option>
                                        <option value="extra_wide">Extra Wide</option>
                                    </select>
                                </div>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-3">
                                <div>
                                    <label for="tpl-hsize" class="flex justify-between text-xs font-medium text-stone-700">
                                        <span>Headline Size</span><span>{{ form.headline_size }}px</span>
                                    </label>
                                    <input id="tpl-hsize" v-model.number="form.headline_size" type="range" min="24" max="88" class="mt-1.5 w-full accent-amber-700">
                                </div>
                                <div>
                                    <label for="tpl-ssize" class="flex justify-between text-xs font-medium text-stone-700">
                                        <span>Subtitle Size</span><span>{{ form.sub_size }}px</span>
                                    </label>
                                    <input id="tpl-ssize" v-model.number="form.sub_size" type="range" min="14" max="42" class="mt-1.5 w-full accent-amber-700">
                                </div>
                                <div>
                                    <label for="tpl-yoff" class="flex justify-between text-xs font-medium text-stone-700">
                                        <span>Vertical Nudge</span><span>{{ form.text_offset_y }}px</span>
                                    </label>
                                    <input id="tpl-yoff" v-model.number="form.text_offset_y" type="range" min="-100" max="100" class="mt-1.5 w-full accent-amber-700">
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <input id="tpl-shadow" v-model="form.text_shadow" type="checkbox" class="h-4 w-4 accent-amber-700">
                                <label for="tpl-shadow" class="text-sm text-stone-800">Enable soft text drop shadow</label>
                            </div>
                        </div>

                        <!-- Tab 3: Colors & Logo -->
                        <div v-show="activeStudioTab === 'style'" class="space-y-4">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wider text-stone-500">Quick Theme Palettes</p>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <button
                                        v-for="pal in colorPalettes"
                                        :key="pal.name"
                                        type="button"
                                        @click="applyPalette(pal)"
                                        class="inline-flex items-center gap-1.5 rounded-full border border-stone-200 bg-white px-3 py-1 text-xs font-medium text-stone-800 hover:bg-stone-50"
                                    >
                                        <span class="h-3 w-3 rounded-full" :style="{ backgroundColor: pal.primary }"></span>
                                        {{ pal.name }}
                                    </button>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                <div>
                                    <label for="tpl-primary" class="block text-xs font-medium text-stone-700">Primary</label>
                                    <input id="tpl-primary" v-model="form.primary_color" type="color" class="mt-1 h-10 w-full cursor-pointer rounded-xl border border-stone-300 p-1">
                                </div>
                                <div>
                                    <label for="tpl-secondary" class="block text-xs font-medium text-stone-700">Gradient End</label>
                                    <input id="tpl-secondary" v-model="form.secondary_color" type="color" class="mt-1 h-10 w-full cursor-pointer rounded-xl border border-stone-300 p-1">
                                </div>
                                <div>
                                    <label for="tpl-accent" class="block text-xs font-medium text-stone-700">Accent</label>
                                    <input id="tpl-accent" v-model="form.accent_color" type="color" class="mt-1 h-10 w-full cursor-pointer rounded-xl border border-stone-300 p-1">
                                </div>
                                <div>
                                    <label for="tpl-text-color" class="block text-xs font-medium text-stone-700">Headline Text</label>
                                    <input id="tpl-text-color" v-model="form.text_color" type="color" class="mt-1 h-10 w-full cursor-pointer rounded-xl border border-stone-300 p-1">
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <input id="tpl-grad" v-model="form.use_gradient" type="checkbox" class="h-4 w-4 accent-amber-700">
                                <label for="tpl-grad" class="text-sm text-stone-800">Use two-tone gradient fill</label>
                            </div>

                            <div class="space-y-3 border-t border-stone-100 pt-3">
                                <div class="flex items-center justify-between gap-2">
                                    <label for="tpl-logo" class="text-xs font-semibold uppercase tracking-wider text-stone-500">Event Logo / Monogram</label>
                                    <button v-if="logoImage" type="button" @click="clearLogo" class="text-xs font-semibold text-rose-700 hover:underline">
                                        Remove logo
                                    </button>
                                </div>
                                <input
                                    id="tpl-logo"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp,image/svg+xml"
                                    @change="onLogoPicked"
                                    class="block w-full text-xs text-stone-700"
                                >
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label for="tpl-lpos" class="block text-xs font-medium text-stone-700">Logo Position</label>
                                        <select id="tpl-lpos" v-model="form.logo_position" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-2.5 text-sm">
                                            <option value="top_center">Top Center</option>
                                            <option value="top_left">Top Left</option>
                                            <option value="top_right">Top Right</option>
                                            <option value="above_text">Above Headline</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="tpl-lsize" class="flex justify-between text-xs font-medium text-stone-700">
                                            <span>Logo Size</span><span>{{ form.logo_size }}px</span>
                                        </label>
                                        <input id="tpl-lsize" v-model.number="form.logo_size" type="range" min="48" max="200" class="mt-2 w-full accent-amber-700">
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-2xl border border-stone-200 bg-stone-50 p-3.5 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-xs font-semibold uppercase tracking-wider text-stone-500">WO Marketing Watermark Slot</span>
                                    <Link
                                        v-if="tenantWatermark.tenant_id"
                                        :href="`/tenants/${tenantWatermark.tenant_id}/settings`"
                                        class="text-xs font-semibold text-amber-800 hover:underline"
                                    >
                                        {{ tenantWatermark.has_image ? 'Change Watermark PNG' : 'Upload Watermark PNG →' }}
                                    </Link>
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label for="tpl-wmslot" class="block text-xs font-medium text-stone-700">Watermark Slot Placement</label>
                                        <select id="tpl-wmslot" v-model="form.watermark_slot" class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-2.5 text-sm">
                                            <option value="none">No Reserved Slot</option>
                                            <option value="bottom-right">Bottom Right</option>
                                            <option value="bottom-left">Bottom Left</option>
                                            <option value="bottom-center">Bottom Center</option>
                                            <option value="top-right">Top Right</option>
                                            <option value="top-left">Top Left</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label for="tpl-wmlabel" class="block text-xs font-medium text-stone-700">Slot Label / Handle (optional)</label>
                                        <input
                                            id="tpl-wmlabel"
                                            v-model="form.watermark_label"
                                            type="text"
                                            maxlength="80"
                                            placeholder="e.g. Photo by @magnolia.wo"
                                            class="mt-1 min-h-10 w-full rounded-xl border border-stone-300 bg-white px-3 text-sm"
                                        >
                                    </div>
                                </div>
                            </div>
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
                            v-if="form.mode === 'studio'"
                            type="button"
                            @click="downloadStudioPng"
                            class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 py-2.5 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                        >
                            Download PNG
                        </button>
                        <button
                            v-if="editingTemplateId"
                            type="button"
                            @click="cancelEditing"
                            class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 py-2.5 text-sm font-semibold text-stone-700 hover:bg-stone-100"
                        >
                            Cancel
                        </button>
                    </div>
                </form>
            </section>

            <!-- Right: Live Interactive Preview -->
            <section class="rounded-2xl border border-stone-200 bg-white p-6 lg:col-span-5 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-base font-semibold text-stone-900">
                        Live Preview ({{ currentRatio.label }})
                    </h2>
                    <label for="sample-photo-upload" class="cursor-pointer text-xs font-semibold text-amber-800 hover:underline">
                        Test with your photo
                    </label>
                    <input id="sample-photo-upload" type="file" accept="image/*" class="visually-hidden" @change="onSamplePhotoPicked">
                </div>

                <div
                    class="relative mx-auto w-full max-w-sm overflow-hidden rounded-2xl border border-stone-200 bg-stone-900"
                    :style="{ aspectRatio: `${currentRatio.w} / ${currentRatio.h}` }"
                >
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

                <div class="flex flex-wrap items-center justify-center gap-2">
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
                        <img :src="template.overlay_url" :alt="`${template.name} overlay`" class="relative h-full w-full object-contain">
                    </div>

                    <div>
                        <h3 class="font-semibold text-stone-900">{{ template.name }}</h3>
                        <p class="text-xs text-stone-500">
                            {{ template.config?.aspect_ratio || '1:1' }} · {{ template.is_published ? 'Published' : 'Draft' }}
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
                No templates created yet. Use the Frame Designer above to build your first twibbon.
            </p>
        </section>
    </AppLayout>
</template>
