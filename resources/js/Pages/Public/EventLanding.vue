<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    event: { type: Object, required: true },
    guestPolicy: { type: Object, required: true },
    guestSession: { type: Object, default: null },
    sessionPhotos: { type: Array, default: () => [] },
    templates: { type: Array, default: () => [] },
});

const activeSession = ref(props.guestSession);
const uploadedPhotos = ref([...props.sessionPhotos]);
const defaultTpl = props.templates.find((t) => t.is_default) ?? (props.guestPolicy.require_frame ? props.templates[0] : null);
const selectedTemplateId = ref(defaultTpl ? defaultTpl.id : null);
const selectedTemplate = computed(() => props.templates.find((t) => t.id === selectedTemplateId.value) ?? null);

// Guest name entry form
const sessionForm = useForm({
    guest_name: '',
    access_pin: '',
    consent: !props.guestPolicy.require_consent,
});

function submitSession() {
    sessionForm.post(`/e/${props.event.slug}/sessions`, {
        preserveScroll: true,
        onSuccess: (page) => {
            if (page.props.guestSession) {
                activeSession.value = page.props.guestSession;
            }
            if (page.props.sessionPhotos) {
                uploadedPhotos.value = page.props.sessionPhotos;
            }
        },
    });
}

// Camera & File Upload State
const cameraActive = ref(false);
const switchingCamera = ref(false);
const cameraError = ref('');
const facingMode = ref('environment');
const cameraDialogRef = ref(null);
const videoRef = ref(null);
const fileInputRef = ref(null);
let mediaStream = null;

const pendingFile = ref(null);
const previewUrl = ref('');
const previewImageEl = ref(null);
const stagedCanvasRef = ref(null);
const cropBoxRef = ref(null);
const cropMode = ref('cover');
const cropZoom = ref(1);
const cropOffsetX = ref(0);
const cropOffsetY = ref(0);
const cropRotate = ref(0);
const cropFilter = ref('none');
const isDraggingCrop = ref(false);
let dragStart = { x: 0, y: 0, offsetX: 0, offsetY: 0 };

const filterOptions = [
    { id: 'none', label: 'Original', css: 'none' },
    { id: 'warm', label: 'Warm', css: 'sepia(0.18) saturate(1.15) brightness(1.03)' },
    { id: 'bw', label: 'B&W', css: 'grayscale(1) contrast(1.08)' },
    { id: 'vintage', label: 'Vintage', css: 'sepia(0.32) contrast(0.92) brightness(1.04)' },
    { id: 'bright', label: 'Bright', css: 'brightness(1.1) contrast(1.06)' },
];

const templateAspect = computed(() => {
    if (!selectedTemplate.value) {
        return 1;
    }
    const w = Number(selectedTemplate.value.width || 1080);
    const h = Number(selectedTemplate.value.height || 1080);
    return w > 0 && h > 0 ? w / h : 1;
});

const pendingIdempotencyKey = ref('');
const caption = ref('');
const uploading = ref(false);
const uploadProgress = ref(0);
const uploadError = ref('');
const uploadSuccess = ref('');

const cropMetrics = computed(() => {
    const img = previewImageEl.value;
    if (!selectedTemplate.value || !img?.naturalWidth || !img?.naturalHeight) {
        return null;
    }

    const nw = img.naturalWidth;
    const nh = img.naturalHeight;
    const cw = 900;
    const ch = Math.max(1, Math.round(cw / templateAspect.value));
    const rad = (cropRotate.value * Math.PI) / 180;
    const rotW = Math.abs(nw * Math.cos(rad)) + Math.abs(nh * Math.sin(rad));
    const rotH = Math.abs(nw * Math.sin(rad)) + Math.abs(nh * Math.cos(rad));

    const baseScale = cropMode.value === 'contain'
        ? Math.min(cw / rotW, ch / rotH)
        : Math.max(cw / rotW, ch / rotH);
    const scale = baseScale * cropZoom.value;
    const scaledRotW = rotW * scale;
    const scaledRotH = rotH * scale;
    const slackX = Math.max(0, (scaledRotW - cw) / 2);
    const slackY = Math.max(0, (scaledRotH - ch) / 2);
    const posX = (cw - scaledRotW) / 2 + cropOffsetX.value * slackX;
    const posY = (ch - scaledRotH) / 2 + cropOffsetY.value * slackY;

    return { nw, nh, cw, ch, rad, scale, scaledRotW, scaledRotH, slackX, slackY, posX, posY };
});

function renderStagedPreview() {
    const canvas = stagedCanvasRef.value;
    const img = previewImageEl.value;
    const m = cropMetrics.value;
    if (!canvas || !img || !m) {
        return;
    }

    if (canvas.width !== m.cw || canvas.height !== m.ch) {
        canvas.width = m.cw;
        canvas.height = m.ch;
    }

    const ctx = canvas.getContext('2d');
    ctx.clearRect(0, 0, m.cw, m.ch);
    const filterDef = filterOptions.find((f) => f.id === cropFilter.value) ?? filterOptions[0];

    if (m.scaledRotW < m.cw || m.scaledRotH < m.ch || Math.abs(cropRotate.value) > 0.01) {
        ctx.save();
        ctx.filter = filterDef.css === 'none'
            ? 'blur(16px) brightness(0.68)'
            : `${filterDef.css} blur(16px) brightness(0.68)`;
        const bgScale = Math.max(m.cw / m.nw, m.ch / m.nh);
        const bw = m.nw * bgScale;
        const bh = m.nh * bgScale;
        ctx.drawImage(img, (m.cw - bw) / 2, (m.ch - bh) / 2, bw, bh);
        ctx.restore();
    }

    ctx.save();
    ctx.filter = filterDef.css;
    ctx.translate(m.posX + m.scaledRotW / 2, m.posY + m.scaledRotH / 2);
    ctx.rotate(m.rad);
    ctx.drawImage(img, -(m.nw * m.scale) / 2, -(m.nh * m.scale) / 2, m.nw * m.scale, m.nh * m.scale);
    ctx.restore();
}

const quotaPercent = computed(() => {
    if (!activeSession.value || !activeSession.value.photo_limit) {
        return 0;
    }

    return Math.min(100, Math.round((activeSession.value.photo_count / activeSession.value.photo_limit) * 100));
});

const isBlocked = computed(() => {
    if (!activeSession.value) {
        return false;
    }

    return !activeSession.value.can_upload;
});

async function startCamera() {
    cameraError.value = '';
    if (!navigator.mediaDevices?.getUserMedia) {
        cameraError.value = 'Camera access is not supported in this browser. Please choose a photo from your gallery.';
        return;
    }

    stopCameraTracks();

    try {
        mediaStream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: facingMode.value },
                width: { ideal: 1920 },
                height: { ideal: 1080 },
            },
            audio: false,
        });
        cameraActive.value = true;
        await nextTick();

        if (cameraDialogRef.value && !cameraDialogRef.value.open) {
            cameraDialogRef.value.showModal();
        }

        requestAnimationFrame(() => {
            if (videoRef.value) {
                videoRef.value.srcObject = mediaStream;
            }
        });
    } catch {
        stopCamera();
        cameraError.value = 'Could not access the camera. Please grant camera permission or upload from your gallery.';
    } finally {
        switchingCamera.value = false;
    }
}

function stopCameraTracks() {
    if (mediaStream) {
        mediaStream.getTracks().forEach((track) => track.stop());
        mediaStream = null;
    }
}

function stopCamera() {
    stopCameraTracks();
    cameraActive.value = false;
    switchingCamera.value = false;
    if (cameraDialogRef.value?.open) {
        cameraDialogRef.value.close();
    }
}

function toggleCameraFacing() {
    if (switchingCamera.value) {
        return;
    }
    switchingCamera.value = true;
    facingMode.value = facingMode.value === 'environment' ? 'user' : 'environment';
    startCamera();
}

function captureFromCamera() {
    const video = videoRef.value;
    if (!video || !video.videoWidth || !video.videoHeight) {
        return;
    }

    const vw = video.videoWidth;
    const vh = video.videoHeight;
    const rect = video.getBoundingClientRect();
    const targetRatio = selectedTemplate.value
        ? templateAspect.value
        : (rect.width > 0 && rect.height > 0 ? rect.width / rect.height : vw / vh);
    const sourceRatio = vw / vh;

    // Match the exact object-cover crop visible inside the viewfinder
    let sx = 0;
    let sy = 0;
    let sw = vw;
    let sh = vh;

    if (sourceRatio > targetRatio) {
        sw = Math.round(vh * targetRatio);
        sx = Math.round((vw - sw) / 2);
    } else if (sourceRatio < targetRatio) {
        sh = Math.round(vw / targetRatio);
        sy = Math.round((vh - sh) / 2);
    }

    const maxEdge = 1440;
    const outScale = Math.min(1, maxEdge / Math.max(sw, sh));
    const outW = Math.max(1, Math.round(sw * outScale));
    const outH = Math.max(1, Math.round(sh * outScale));

    const canvas = document.createElement('canvas');
    canvas.width = outW;
    canvas.height = outH;
    const ctx = canvas.getContext('2d');

    if (facingMode.value === 'user') {
        ctx.translate(outW, 0);
        ctx.scale(-1, 1);
    }

    ctx.drawImage(video, sx, sy, sw, sh, 0, 0, outW, outH);

    canvas.toBlob(
        (blob) => {
            if (!blob) {
                return;
            }
            const file = new File([blob], `camera-${Date.now()}.jpg`, { type: 'image/jpeg' });
            stageFile(file);
            stopCamera();
        },
        'image/jpeg',
        0.92,
    );
}

function onFilePicked(event) {
    const file = event.target.files?.[0];
    if (file) {
        stageFile(file);
    }
}

function stageFile(file) {
    clearPreview();
    pendingFile.value = file;
    previewUrl.value = URL.createObjectURL(file);
    pendingIdempotencyKey.value =
        typeof crypto?.randomUUID === 'function'
            ? crypto.randomUUID()
            : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
    uploadError.value = '';
    uploadSuccess.value = '';
}

function resetCrop(mode = 'cover') {
    cropMode.value = mode;
    cropZoom.value = 1;
    cropOffsetX.value = 0;
    cropOffsetY.value = 0;
    cropRotate.value = 0;
    cropFilter.value = 'none';
}

function rotateStep(deltaDeg) {
    let next = cropRotate.value + deltaDeg;
    if (next > 180) {
        next -= 360;
    } else if (next < -180) {
        next += 360;
    }
    cropRotate.value = next;
}

function onPreviewLoaded(e) {
    previewImageEl.value = e.target;
    nextTick(renderStagedPreview);
}

function onCropPointerDown(e) {
    if (!selectedTemplate.value || !cropMetrics.value) {
        return;
    }
    if (cropMetrics.value.slackX <= 0 && cropMetrics.value.slackY <= 0) {
        return;
    }
    isDraggingCrop.value = true;
    dragStart = {
        x: e.clientX,
        y: e.clientY,
        offsetX: cropOffsetX.value,
        offsetY: cropOffsetY.value,
    };
    e.currentTarget?.setPointerCapture?.(e.pointerId);
}

function onCropPointerMove(e) {
    if (!isDraggingCrop.value || !cropBoxRef.value || !cropMetrics.value) {
        return;
    }
    const boxW = cropBoxRef.value.clientWidth || 1;
    const boxH = cropBoxRef.value.clientHeight || 1;
    const scaleToCanvasX = cropMetrics.value.cw / boxW;
    const scaleToCanvasY = cropMetrics.value.ch / boxH;
    const dxCanvas = (e.clientX - dragStart.x) * scaleToCanvasX;
    const dyCanvas = (e.clientY - dragStart.y) * scaleToCanvasY;

    if (cropMetrics.value.slackX > 0) {
        cropOffsetX.value = Math.max(-1, Math.min(1, dragStart.offsetX + dxCanvas / cropMetrics.value.slackX));
    }
    if (cropMetrics.value.slackY > 0) {
        cropOffsetY.value = Math.max(-1, Math.min(1, dragStart.offsetY + dyCanvas / cropMetrics.value.slackY));
    }
}

function onCropPointerEnd(e) {
    isDraggingCrop.value = false;
    try {
        e.currentTarget?.releasePointerCapture?.(e.pointerId);
    } catch {
        // ignore
    }
}

function clearPreview() {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }
    pendingFile.value = null;
    previewUrl.value = '';
    previewImageEl.value = null;
    resetCrop('cover');
    pendingIdempotencyKey.value = '';
    caption.value = '';
    uploadProgress.value = 0;
    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

watch(
    () => [selectedTemplateId.value, cropMode.value, cropZoom.value, cropOffsetX.value, cropOffsetY.value, cropRotate.value, cropFilter.value],
    () => nextTick(renderStagedPreview),
);

function getXsrfToken() {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

function uploadPhoto() {
    if (!pendingFile.value || uploading.value || isBlocked.value) {
        return;
    }

    uploading.value = true;
    uploadProgress.value = 0;
    uploadError.value = '';
    uploadSuccess.value = '';

    const body = new FormData();
    body.append('photo', pendingFile.value);
    body.append('idempotency_key', pendingIdempotencyKey.value);
    if (selectedTemplateId.value) {
        body.append('template_id', String(selectedTemplateId.value));
        body.append('crop_mode', cropMode.value);
        body.append('crop_zoom', String(cropZoom.value));
        body.append('crop_offset_x', String(cropOffsetX.value));
        body.append('crop_offset_y', String(cropOffsetY.value));
        body.append('crop_rotate', String(cropRotate.value));
        body.append('crop_filter', cropFilter.value);
    }
    if (caption.value.trim()) {
        body.append('caption', caption.value.trim());
    }

    const xhr = new XMLHttpRequest();
    xhr.open('POST', `/e/${props.event.slug}/uploads`, true);
    xhr.timeout = 60000;
    xhr.withCredentials = true;
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    const xsrf = getXsrfToken();
    if (xsrf) {
        xhr.setRequestHeader('X-XSRF-TOKEN', xsrf);
    }

    xhr.upload.onprogress = (e) => {
        if (e.lengthComputable) {
            uploadProgress.value = Math.round((e.loaded / e.total) * 100);
        }
    };

    xhr.onload = () => {
        uploading.value = false;
        try {
            const payload = JSON.parse(xhr.responseText || '{}');
            if (xhr.status >= 200 && xhr.status < 300) {
                if (payload.session) {
                    activeSession.value = payload.session;
                }
                if (payload.photo && !uploadedPhotos.value.some((p) => p.id === payload.photo.id)) {
                    uploadedPhotos.value.unshift(payload.photo);
                }
                uploadSuccess.value = payload.duplicate
                    ? 'Photo already recorded in your session.'
                    : 'Photo uploaded successfully!';
                clearPreview();
                return;
            }

            const firstError =
                payload.errors?.photo?.[0] ||
                payload.errors?.session?.[0] ||
                payload.message ||
                'Upload failed. You can safely retry.';
            uploadError.value = firstError;
        } catch {
            uploadError.value = 'Unexpected server response. Please retry.';
        }
    };

    xhr.onerror = () => {
        uploading.value = false;
        uploadError.value = 'Network interrupted. Your quota was not consumed — tap Retry Upload.';
    };

    xhr.ontimeout = () => {
        uploading.value = false;
        uploadError.value = 'Upload timed out on slow connection. Your quota was not consumed — tap Retry Upload.';
    };

    xhr.send(body);
}

onBeforeUnmount(() => {
    stopCamera();
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }
});
</script>

<template>
    <Head :title="event.title" />
    <div class="min-h-screen bg-stone-50 text-stone-900 flex flex-col">
        <header class="border-b border-stone-200 bg-white">
            <div class="mx-auto flex max-w-xl items-center justify-between px-4 py-3">
                <span class="text-sm font-semibold tracking-tight text-stone-900">WedMoments</span>
                <div class="flex items-center gap-2">
                    <Link
                        v-if="guestPolicy.gallery_accessible"
                        :href="`/e/${event.slug}/gallery`"
                        class="rounded-full border border-stone-300 bg-white px-3 py-1 text-xs font-semibold text-stone-800 hover:bg-stone-100"
                    >
                        View Gallery
                    </Link>
                    <span class="rounded-full bg-stone-100 px-3 py-1 text-xs font-medium text-stone-700">
                        {{ event.timezone }}
                    </span>
                </div>
            </div>
        </header>

        <main id="main-content" class="mx-auto flex w-full max-w-xl flex-1 flex-col px-4 py-6 sm:py-10">
            <article class="rounded-3xl border border-stone-200 bg-white p-6 shadow-xs sm:p-8">
                <div
                    class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold"
                    :style="{
                        backgroundColor: event.branding.accent_color,
                        color: event.branding.primary_color,
                    }"
                >
                    {{ event.event_date || 'Event Moment Booth' }}
                </div>

                <h1 class="mt-4 text-3xl font-bold tracking-tight text-stone-950">
                    {{ event.title }}
                </h1>
                <p v-if="event.subtitle" class="mt-1 text-base font-medium text-stone-600">
                    {{ event.subtitle }}
                </p>
                <p v-if="event.venue_name" class="mt-1 text-sm text-stone-500">
                    {{ event.venue_name }}
                </p>
                <p class="mt-3 text-sm leading-relaxed text-stone-700">
                    {{ event.branding.welcome_message }}
                </p>

                <div
                    v-if="guestPolicy.gallery_accessible"
                    class="mt-5 flex items-center justify-between gap-3 rounded-2xl border border-stone-200 bg-stone-50 p-3.5"
                >
                    <p class="text-xs text-stone-600">
                        Browse & download approved event photos anytime without using your upload quota.
                    </p>
                    <Link
                        :href="`/e/${event.slug}/gallery`"
                        class="min-h-11 shrink-0 inline-flex items-center rounded-xl border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-900 hover:bg-stone-100"
                    >
                        View Gallery
                    </Link>
                </div>

                <!-- Event paused / draft / archived -->
                <div
                    v-if="!event.is_accepting_guests"
                    role="status"
                    class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"
                >
                    This event is currently <strong>{{ event.status }}</strong> and is not accepting guest photo uploads right now.
                </div>

                <!-- Step 1: Mandatory Guest Name Form -->
                <section v-else-if="!activeSession || activeSession.status === 'expired' || activeSession.status === 'revoked'" class="mt-6">
                    <div
                        v-if="activeSession?.status === 'expired'"
                        role="alert"
                        class="mb-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"
                    >
                        Your previous upload session has expired. Enter your name to start a new session if permitted.
                    </div>
                    <div
                        v-else-if="activeSession?.status === 'revoked'"
                        role="alert"
                        class="mb-4 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900"
                    >
                        Your previous session was revoked by the organizer.
                    </div>

                    <form @submit.prevent="submitSession" class="space-y-4">
                        <div>
                            <label for="guest-name-input" class="block text-sm font-semibold text-stone-900">
                                Your Name <span aria-hidden="true" class="text-rose-600">*</span>
                            </label>
                            <p id="guest-name-help" class="mt-0.5 text-xs text-stone-500">
                                Required before taking or uploading photos (up to {{ guestPolicy.photo_limit_per_session }} photos per session).
                            </p>
                            <input
                                id="guest-name-input"
                                v-model="sessionForm.guest_name"
                                name="guest_name"
                                type="text"
                                autocomplete="name"
                                enterkeyhint="done"
                                required
                                :aria-invalid="Boolean(sessionForm.errors.guest_name)"
                                :aria-describedby="sessionForm.errors.guest_name ? 'guest-name-error' : 'guest-name-help'"
                                class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                            >
                            <p v-if="sessionForm.errors.guest_name" id="guest-name-error" role="alert" class="mt-1 text-sm text-rose-700">
                                {{ sessionForm.errors.guest_name }}
                            </p>
                        </div>

                        <div v-if="guestPolicy.requires_access_pin">
                            <label for="guest-pin-input" class="block text-sm font-semibold text-stone-900">
                                Event PIN <span aria-hidden="true" class="text-rose-600">*</span>
                            </label>
                            <input
                                id="guest-pin-input"
                                v-model="sessionForm.access_pin"
                                name="access_pin"
                                type="password"
                                inputmode="numeric"
                                required
                                :aria-invalid="Boolean(sessionForm.errors.access_pin)"
                                :aria-describedby="sessionForm.errors.access_pin ? 'guest-pin-error' : undefined"
                                class="mt-1.5 min-h-12 w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-base text-stone-900"
                            >
                            <p v-if="sessionForm.errors.access_pin" id="guest-pin-error" role="alert" class="mt-1 text-sm text-rose-700">
                                {{ sessionForm.errors.access_pin }}
                            </p>
                        </div>

                        <div v-if="guestPolicy.require_consent" class="rounded-xl border border-stone-200 bg-stone-50 p-3.5">
                            <div class="flex items-start gap-2.5">
                                <input
                                    id="guest-consent"
                                    v-model="sessionForm.consent"
                                    name="consent"
                                    type="checkbox"
                                    required
                                    class="mt-1 h-4 w-4 accent-amber-700"
                                >
                                <label for="guest-consent" class="text-xs leading-relaxed text-stone-700">
                                    {{ guestPolicy.consent_text || 'I understand that accepted photos may be visible in the event gallery to the organizer and guests according to event privacy settings.' }}
                                </label>
                            </div>
                            <p v-if="sessionForm.errors.consent" role="alert" class="mt-1 text-xs text-rose-700">
                                {{ sessionForm.errors.consent }}
                            </p>
                        </div>

                        <button
                            type="submit"
                            :disabled="sessionForm.processing"
                            class="min-h-12 w-full rounded-xl px-5 py-3 text-base font-semibold text-white disabled:opacity-60"
                            :style="{ backgroundColor: event.branding.primary_color }"
                        >
                            {{ sessionForm.processing ? 'Starting session...' : 'Continue to Camera & Upload' }}
                        </button>
                    </form>
                </section>

                <!-- Step 2: Active / Exhausted Guest Session -->
                <section v-else class="mt-6 space-y-5">
                    <div class="rounded-2xl border border-stone-200 bg-stone-50 p-4">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-sm font-semibold text-stone-900">
                                Welcome, {{ activeSession.guest_name }}
                            </p>
                            <span class="rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-stone-800 border border-stone-200">
                                {{ activeSession.photo_count }} / {{ activeSession.photo_limit }} photos used
                            </span>
                        </div>
                        <div class="mt-2.5 h-2 w-full overflow-hidden rounded-full bg-stone-200" aria-hidden="true">
                            <div
                                class="h-full transition-all duration-300"
                                :style="{
                                    width: `${quotaPercent}%`,
                                    backgroundColor: isBlocked ? '#e11d48' : event.branding.primary_color,
                                }"
                            ></div>
                        </div>
                        <p class="mt-2 text-xs font-medium text-stone-700">
                            <template v-if="activeSession.remaining_quota > 0">
                                {{ activeSession.remaining_quota }} photo(s) remaining in this session.
                            </template>
                            <template v-else>
                                0 photos remaining — quota exhausted.
                            </template>
                        </p>
                    </div>

                    <!-- Exhausted state -->
                    <div
                        v-if="activeSession.status === 'exhausted'"
                        role="status"
                        class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900"
                    >
                        You have used all {{ activeSession.photo_limit }} uploads in this session. Further uploads are blocked,
                        but you can still view and download photos in the event gallery.
                    </div>

                    <!-- Camera & Upload Controls -->
                    <div v-else class="space-y-4">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <button
                                type="button"
                                @click="cameraActive ? stopCamera() : startCamera()"
                                class="min-h-12 rounded-xl px-4 py-3 text-sm font-semibold text-white"
                                :style="{ backgroundColor: event.branding.primary_color }"
                            >
                                {{ cameraActive ? 'Close Camera' : 'Take Photo' }}
                            </button>

                            <label
                                for="gallery-file-input"
                                class="min-h-12 inline-flex cursor-pointer items-center justify-center rounded-xl border border-stone-300 bg-white px-4 py-3 text-sm font-semibold text-stone-900 hover:bg-stone-100"
                            >
                                Upload from Gallery
                            </label>
                            <input
                                id="gallery-file-input"
                                ref="fileInputRef"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="visually-hidden"
                                @change="onFilePicked"
                            >
                        </div>

                        <p v-if="cameraError" role="alert" class="text-xs text-rose-700">
                            {{ cameraError }}
                        </p>

                        <!-- Fullscreen Native-Style Camera Viewfinder -->
                        <dialog
                            ref="cameraDialogRef"
                            aria-labelledby="camera-dialog-title"
                            class="fixed inset-0 m-0 h-dvh w-screen max-h-none max-w-none border-0 bg-black p-0 text-white backdrop:bg-black open:flex open:flex-col"
                            @cancel.prevent="stopCamera"
                        >
                            <h1 id="camera-dialog-title" class="visually-hidden">
                                Camera Viewfinder — {{ event.title }}
                            </h1>

                            <div class="relative flex flex-1 items-center justify-center overflow-hidden bg-black">
                                <div
                                    class="relative overflow-hidden bg-black"
                                    :class="selectedTemplate ? 'rounded-2xl shadow-2xl w-full' : 'h-full w-full'"
                                    :style="selectedTemplate ? { aspectRatio: `${selectedTemplate.width || 1080} / ${selectedTemplate.height || 1080}`, maxWidth: `min(100vw, calc((100dvh - 13.5rem) * ${templateAspect}))` } : {}"
                                >
                                    <video
                                        ref="videoRef"
                                        autoplay
                                        playsinline
                                        muted
                                        class="h-full w-full object-cover"
                                        :class="facingMode === 'user' ? '-scale-x-100' : ''"
                                    ></video>

                                    <img
                                        v-if="selectedTemplate"
                                        :src="selectedTemplate.overlay_url"
                                        :alt="`${selectedTemplate.name} frame overlay`"
                                        class="pointer-events-none absolute inset-0 h-full w-full object-fill"
                                    >
                                </div>

                                <!-- Top HUD -->
                                <div class="absolute inset-x-0 top-0 flex items-center justify-between gap-3 bg-linear-to-b from-black/75 via-black/35 to-transparent px-4 pt-[max(1rem,env(safe-area-inset-top))] pb-8">
                                    <button
                                        type="button"
                                        autofocus
                                        @click="stopCamera"
                                        aria-label="Close camera"
                                        class="min-h-11 inline-flex items-center gap-1.5 rounded-full bg-black/55 px-4 py-2 text-sm font-semibold text-white backdrop-blur-sm hover:bg-black/75"
                                    >
                                        <span aria-hidden="true">✕</span>
                                        <span>Close</span>
                                    </button>

                                    <span class="rounded-full bg-black/55 px-3.5 py-1.5 text-xs font-semibold text-white backdrop-blur-sm">
                                        {{ activeSession.remaining_quota }} left ({{ activeSession.photo_count }}/{{ activeSession.photo_limit }})
                                    </span>
                                </div>

                                <!-- Optional frame pills inside camera -->
                                <div
                                    v-if="templates.length"
                                    class="absolute inset-x-0 bottom-3 flex justify-center gap-2 overflow-x-auto px-4"
                                >
                                    <button
                                        v-if="!guestPolicy.require_frame"
                                        type="button"
                                        @click="selectedTemplateId = null"
                                        class="min-h-9 shrink-0 rounded-full px-3 py-1 text-xs font-semibold backdrop-blur-sm"
                                        :class="selectedTemplateId === null ? 'bg-amber-600 text-white' : 'bg-black/55 text-white/90'"
                                    >
                                        No Frame
                                    </button>
                                    <button
                                        v-for="tpl in templates"
                                        :key="tpl.id"
                                        type="button"
                                        @click="selectedTemplateId = tpl.id"
                                        class="min-h-9 shrink-0 rounded-full px-3 py-1 text-xs font-semibold backdrop-blur-sm"
                                        :class="selectedTemplateId === tpl.id ? 'bg-amber-600 text-white' : 'bg-black/55 text-white/90'"
                                    >
                                        {{ tpl.name }}
                                    </button>
                                </div>
                            </div>

                            <!-- Bottom Native Shutter Controls -->
                            <div class="flex items-center justify-between gap-4 bg-black px-6 pt-4 pb-[max(1.5rem,env(safe-area-inset-bottom))] sm:px-10">
                                <label
                                    for="gallery-file-input"
                                    @click="stopCamera"
                                    class="min-h-11 min-w-20 inline-flex cursor-pointer items-center justify-center rounded-full border border-white/25 bg-white/10 px-4 py-2 text-xs font-semibold text-white hover:bg-white/20"
                                >
                                    Gallery
                                </label>

                                <button
                                    type="button"
                                    @click="captureFromCamera"
                                    aria-label="Take photo"
                                    class="flex h-18 w-18 items-center justify-center rounded-full border-4 border-white bg-white/20 p-1 transition active:scale-95"
                                >
                                    <span class="h-full w-full rounded-full bg-white"></span>
                                </button>

                                <button
                                    type="button"
                                    :disabled="switchingCamera"
                                    @click="toggleCameraFacing"
                                    aria-label="Switch camera"
                                    class="min-h-11 min-w-20 rounded-full border border-white/25 bg-white/10 px-4 py-2 text-xs font-semibold text-white hover:bg-white/20 disabled:opacity-50"
                                >
                                    Flip
                                </button>
                            </div>
                        </dialog>

                        <!-- Staged Photo Preview & Upload -->
                        <div v-if="previewUrl" class="rounded-2xl border border-stone-200 bg-stone-50 p-4 space-y-3">
                            <div
                                ref="cropBoxRef"
                                class="relative mx-auto overflow-hidden rounded-xl bg-stone-900 select-none"
                                :class="selectedTemplate ? 'w-full max-w-sm touch-none cursor-grab active:cursor-grabbing' : ''"
                                :style="selectedTemplate ? { aspectRatio: `${selectedTemplate.width || 1080} / ${selectedTemplate.height || 1080}` } : {}"
                                @pointerdown="onCropPointerDown"
                                @pointermove="onCropPointerMove"
                                @pointerup="onCropPointerEnd"
                                @pointercancel="onCropPointerEnd"
                            >
                                <img
                                    :src="previewUrl"
                                    alt="Selected photo preview"
                                    draggable="false"
                                    @load="onPreviewLoaded"
                                    :class="selectedTemplate ? 'visually-hidden' : 'max-h-80 w-full object-contain'"
                                >
                                <canvas
                                    v-if="selectedTemplate"
                                    ref="stagedCanvasRef"
                                    class="pointer-events-none block h-full w-full"
                                ></canvas>
                                <img
                                    v-if="selectedTemplate"
                                    :src="selectedTemplate.overlay_url"
                                    :alt="`${selectedTemplate.name} frame overlay`"
                                    draggable="false"
                                    class="pointer-events-none absolute inset-0 h-full w-full object-fill"
                                >
                            </div>

                            <!-- Interactive Frame Adjuster (Pan / Zoom / Rotate / Filter / Fit vs Fill) -->
                            <div v-if="selectedTemplate" class="rounded-xl border border-stone-200 bg-white p-3 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-xs font-medium text-stone-600">
                                        Drag photo to adjust inside frame
                                    </span>
                                    <div class="inline-flex rounded-lg border border-stone-200 bg-stone-50 p-0.5">
                                        <button
                                            type="button"
                                            @click="cropMode = 'cover'; cropOffsetX = 0; cropOffsetY = 0;"
                                            class="rounded-md px-2.5 py-1 text-xs font-semibold transition"
                                            :class="cropMode === 'cover' ? 'bg-white text-stone-900 shadow-xs' : 'text-stone-600'"
                                        >
                                            Fill Frame
                                        </button>
                                        <button
                                            type="button"
                                            @click="cropMode = 'contain'; cropOffsetX = 0; cropOffsetY = 0;"
                                            class="rounded-md px-2.5 py-1 text-xs font-semibold transition"
                                            :class="cropMode === 'contain' ? 'bg-white text-stone-900 shadow-xs' : 'text-stone-600'"
                                        >
                                            Fit Full Photo
                                        </button>
                                    </div>
                                </div>

                                <div class="grid gap-2.5 sm:grid-cols-2">
                                    <div class="flex items-center gap-2">
                                        <label for="crop-zoom-slider" class="text-xs font-medium text-stone-700 shrink-0 w-18">
                                            Zoom {{ cropZoom.toFixed(1) }}×
                                        </label>
                                        <input
                                            id="crop-zoom-slider"
                                            v-model.number="cropZoom"
                                            type="range"
                                            min="1"
                                            max="3"
                                            step="0.05"
                                            class="w-full accent-amber-700"
                                        >
                                    </div>

                                    <div class="flex items-center gap-2">
                                        <label for="crop-rotate-slider" class="text-xs font-medium text-stone-700 shrink-0 w-18">
                                            Rotate {{ cropRotate }}°
                                        </label>
                                        <input
                                            id="crop-rotate-slider"
                                            v-model.number="cropRotate"
                                            type="range"
                                            min="-180"
                                            max="180"
                                            step="1"
                                            class="w-full accent-amber-700"
                                        >
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap gap-1">
                                        <button
                                            v-for="f in filterOptions"
                                            :key="f.id"
                                            type="button"
                                            @click="cropFilter = f.id"
                                            class="rounded-full border px-2.5 py-1 text-[11px] font-semibold transition"
                                            :class="cropFilter === f.id ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-200 text-stone-700'"
                                        >
                                            {{ f.label }}
                                        </button>
                                    </div>

                                    <div class="flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="rotateStep(-90)"
                                            class="rounded-lg border border-stone-300 px-2 py-1 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                                        >
                                            ↺ 90°
                                        </button>
                                        <button
                                            type="button"
                                            @click="rotateStep(90)"
                                            class="rounded-lg border border-stone-300 px-2 py-1 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                                        >
                                            ↻ 90°
                                        </button>
                                        <button
                                            type="button"
                                            @click="resetCrop(cropMode)"
                                            class="rounded-lg border border-stone-300 px-2.5 py-1 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                                        >
                                            Reset
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div v-if="templates.length">
                                <p class="text-xs font-medium text-stone-700">
                                    Frame / Twibbon {{ guestPolicy.require_frame ? '(Required)' : '(Optional)' }}
                                </p>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <button
                                        v-if="!guestPolicy.require_frame"
                                        type="button"
                                        @click="selectedTemplateId = null"
                                        class="min-h-9 rounded-lg border px-3 py-1 text-xs font-semibold"
                                        :class="selectedTemplateId === null ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-300 bg-white text-stone-700'"
                                    >
                                        No Frame
                                    </button>
                                    <button
                                        v-for="tpl in templates"
                                        :key="tpl.id"
                                        type="button"
                                        @click="selectedTemplateId = tpl.id"
                                        class="min-h-9 rounded-lg border px-3 py-1 text-xs font-semibold"
                                        :class="selectedTemplateId === tpl.id ? 'border-amber-700 bg-amber-50 text-amber-900' : 'border-stone-300 bg-white text-stone-700'"
                                    >
                                        {{ tpl.name }}
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label for="photo-caption" class="block text-xs font-medium text-stone-700">
                                    Optional caption
                                </label>
                                <input
                                    id="photo-caption"
                                    v-model="caption"
                                    type="text"
                                    maxlength="280"
                                    class="mt-1 min-h-11 w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                                >
                            </div>

                            <div v-if="uploading" class="space-y-1">
                                <progress :value="uploadProgress" max="100" class="w-full h-2"></progress>
                                <p class="text-xs text-stone-600">Uploading... {{ uploadProgress }}%</p>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    :disabled="uploading"
                                    @click="uploadPhoto"
                                    class="min-h-11 flex-1 rounded-xl bg-stone-900 px-4 py-2 text-sm font-semibold text-white hover:bg-stone-800 disabled:opacity-60"
                                >
                                    {{ uploadError ? 'Retry Upload' : 'Confirm & Upload Photo' }}
                                </button>
                                <button
                                    type="button"
                                    :disabled="uploading"
                                    @click="clearPreview(); startCamera();"
                                    class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-700 hover:bg-stone-100"
                                >
                                    Retake
                                </button>
                                <button
                                    type="button"
                                    :disabled="uploading"
                                    @click="clearPreview"
                                    class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-700 hover:bg-stone-100"
                                >
                                    Cancel
                                </button>
                            </div>
                        </div>
                    </div>

                    <div aria-live="polite" class="space-y-2">
                        <p v-if="uploadSuccess" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-sm text-emerald-900">
                            {{ uploadSuccess }}
                        </p>
                        <p v-if="uploadError" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-sm text-rose-900">
                            {{ uploadError }}
                        </p>
                    </div>

                    <!-- Session Uploads Grid -->
                    <div v-if="uploadedPhotos.length" class="pt-2">
                        <h2 class="text-sm font-semibold text-stone-900">Your Uploaded Photos</h2>
                        <ul class="mt-3 grid grid-cols-3 gap-2">
                            <li v-for="photo in uploadedPhotos" :key="photo.id" class="overflow-hidden rounded-xl border border-stone-200 bg-stone-100">
                                <img
                                    :src="photo.thumb_url"
                                    :alt="`Photo uploaded by ${photo.guest_name}`"
                                    class="aspect-square w-full object-cover"
                                >
                            </li>
                        </ul>
                    </div>
                </section>
            </article>
        </main>

        <footer class="py-5 text-center text-xs text-stone-500">
            WedMoments — Every Moment Deserves to Be Remembered · Powered by <span class="font-semibold text-stone-700">YTCode</span>
        </footer>
    </div>
</template>
