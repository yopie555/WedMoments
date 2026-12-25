<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Template;
use App\Models\TemplateAsset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Manages event twibbon/frame templates, transparent PNG overlays, and publication defaults.
 */
class TemplateService
{
    public function __construct(
        private readonly StorageService $storage,
        private readonly AuditLogService $auditLogs,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(
        Event $event,
        User $actor,
        array $data,
        ?UploadedFile $overlayFile = null,
        ?string $ipAddress = null,
    ): Template {
        [$pngBytes, $width, $height] = $this->resolveOverlayPng($event, $data, $overlayFile);

        return DB::transaction(function () use ($event, $actor, $data, $pngBytes, $width, $height, $ipAddress): Template {
            $isDefault = (bool) ($data['is_default'] ?? false);
            $isPublished = (bool) ($data['is_published'] ?? true);

            if ($isDefault) {
                $event->templates()->update(['is_default' => false]);
            }

            $objectKey = sprintf(
                'events/%d/templates/overlay-%s.png',
                $event->getKey(),
                Str::ulid()->toBase32(),
            );

            $overlayObj = $this->storage->storeBytes(
                event: $event,
                objectKey: $objectKey,
                bytes: $pngBytes,
                mimeType: 'image/png',
                width: $width,
                height: $height,
            );

            $template = Template::query()->create([
                'tenant_id' => $event->tenant_id,
                'event_id' => $event->getKey(),
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'overlay_object_id' => $overlayObj->getKey(),
                'config' => $this->buildConfig($event, $data, $width, $height),
                'is_published' => $isPublished,
                'is_default' => $isDefault,
                'sort_order' => (int) ($event->templates()->max('sort_order') ?? 0) + 1,
            ]);

            TemplateAsset::query()->create([
                'template_id' => $template->getKey(),
                'type' => 'overlay_png',
                'storage_object_id' => $overlayObj->getKey(),
                'metadata' => ['width' => $width, 'height' => $height],
            ]);

            $this->auditLogs->record(
                action: 'template.created',
                actor: $actor,
                tenant: $event->tenant,
                subject: $template,
                metadata: ['event_id' => $event->getKey(), 'is_published' => $isPublished],
                ipAddress: $ipAddress,
            );

            return $template->load('overlayObject');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Template $template,
        User $actor,
        array $data,
        ?UploadedFile $overlayFile = null,
        ?string $ipAddress = null,
    ): Template {
        $template->loadMissing('event', 'overlayObject');
        $event = $template->event;

        $oldOverlay = $template->overlayObject;
        $newOverlayData = null;

        if ($overlayFile !== null || (bool) ($data['regenerate_overlay'] ?? true)) {
            $newOverlayData = $this->resolveOverlayPng($event, $data, $overlayFile);
        }

        return DB::transaction(function () use ($template, $event, $actor, $data, $oldOverlay, $newOverlayData, $ipAddress): Template {
            $isPublished = array_key_exists('is_published', $data)
                ? (bool) $data['is_published']
                : $template->is_published;

            $isDefault = array_key_exists('is_default', $data)
                ? (bool) $data['is_default']
                : $template->is_default;

            if ($isDefault) {
                Template::query()
                    ->where('event_id', $event->getKey())
                    ->where('id', '!=', $template->getKey())
                    ->update(['is_default' => false]);
            }

            $overlayId = $template->overlay_object_id;
            $width = $oldOverlay?->width ?? 1080;
            $height = $oldOverlay?->height ?? 1080;

            if ($newOverlayData !== null) {
                [$pngBytes, $width, $height] = $newOverlayData;
                $objectKey = sprintf(
                    'events/%d/templates/overlay-%s.png',
                    $event->getKey(),
                    Str::ulid()->toBase32(),
                );

                $overlayObj = $this->storage->storeBytes(
                    event: $event,
                    objectKey: $objectKey,
                    bytes: $pngBytes,
                    mimeType: 'image/png',
                    width: $width,
                    height: $height,
                );

                $overlayId = $overlayObj->getKey();

                TemplateAsset::query()->create([
                    'template_id' => $template->getKey(),
                    'type' => 'overlay_png',
                    'storage_object_id' => $overlayObj->getKey(),
                    'metadata' => ['width' => $width, 'height' => $height],
                ]);
            }

            $template->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'overlay_object_id' => $overlayId,
                'config' => $this->buildConfig($event, $data, $width, $height),
                'is_published' => $isPublished,
                'is_default' => $isPublished ? $isDefault : false,
            ]);

            if ($newOverlayData !== null && $oldOverlay !== null && $oldOverlay->getKey() !== $overlayId) {
                $this->storage->deleteQuietly($oldOverlay);
            }

            $this->auditLogs->record(
                action: 'template.updated',
                actor: $actor,
                tenant: $event->tenant,
                subject: $template,
                metadata: ['event_id' => $event->getKey()],
                ipAddress: $ipAddress,
            );

            return $template->fresh('overlayObject');
        });
    }

    public function setPublished(Template $template, User $actor, bool $published, ?string $ipAddress = null): Template
    {
        $template->update([
            'is_published' => $published,
            'is_default' => $published ? $template->is_default : false,
        ]);

        $this->auditLogs->record(
            action: $published ? 'template.published' : 'template.unpublished',
            actor: $actor,
            tenant: $template->tenant,
            subject: $template,
            ipAddress: $ipAddress,
        );

        return $template->fresh();
    }

    public function setDefault(Template $template, User $actor, ?string $ipAddress = null): Template
    {
        return DB::transaction(function () use ($template, $actor, $ipAddress): Template {
            Template::query()
                ->where('event_id', $template->event_id)
                ->update(['is_default' => false]);

            $template->update([
                'is_published' => true,
                'is_default' => true,
            ]);

            $this->auditLogs->record(
                action: 'template.set_default',
                actor: $actor,
                tenant: $template->tenant,
                subject: $template,
                ipAddress: $ipAddress,
            );

            return $template->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: int, 2: int}
     */
    private function resolveOverlayPng(Event $event, array $data, ?UploadedFile $overlayFile): array
    {
        if ($overlayFile !== null) {
            $pngBytes = @file_get_contents($overlayFile->getRealPath());
            if ($pngBytes === false || $pngBytes === '') {
                throw ValidationException::withMessages(['overlay' => 'Uploaded overlay file could not be read.']);
            }
            $info = @getimagesizefromstring($pngBytes);
            if ($info === false || ($info['mime'] ?? '') !== 'image/png') {
                throw ValidationException::withMessages(['overlay' => 'Twibbon overlay must be a valid PNG image with transparency.']);
            }

            return [$pngBytes, (int) $info[0], (int) $info[1]];
        }

        [$width, $height] = $this->dimensionsForAspectRatio((string) ($data['aspect_ratio'] ?? '1:1'));

        $pngBytes = $this->generateStudioFramePng(
            width: $width,
            height: $height,
            headline: (string) ($data['headline'] ?? $event->title),
            dateLabel: (string) ($data['date_label'] ?? ($event->event_date?->format('d M Y') ?? 'WedMoments')),
            borderColorHex: (string) ($data['primary_color'] ?? ($event->branding['primary_color'] ?? '#b45309')),
            accentColorHex: (string) ($data['accent_color'] ?? ($event->branding['accent_color'] ?? '#fef3c7')),
        );

        return [$pngBytes, $width, $height];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function dimensionsForAspectRatio(string $ratio): array
    {
        return match ($ratio) {
            '4:5' => [1080, 1350],
            '9:16' => [1080, 1920],
            '4:3' => [1440, 1080],
            default => [1080, 1080],
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function buildConfig(Event $event, array $data, int $width, int $height): array
    {
        return [
            'mode' => $data['mode'] ?? 'studio',
            'aspect_ratio' => $data['aspect_ratio'] ?? '1:1',
            'width' => $width,
            'height' => $height,
            'layout_style' => $data['layout_style'] ?? 'classic_border',
            'badge_label' => $data['badge_label'] ?? '',
            'headline' => $data['headline'] ?? $event->title,
            'date_label' => $data['date_label'] ?? ($event->event_date?->format('d M Y') ?? ''),
            'sub_label' => $data['sub_label'] ?? '',
            'primary_color' => $data['primary_color'] ?? ($event->branding['primary_color'] ?? '#b45309'),
            'secondary_color' => $data['secondary_color'] ?? '#78350f',
            'use_gradient' => (bool) ($data['use_gradient'] ?? false),
            'accent_color' => $data['accent_color'] ?? ($event->branding['accent_color'] ?? '#fef3c7'),
            'text_color' => $data['text_color'] ?? '#ffffff',
            'typography' => $data['typography'] ?? 'serif',
            'text_align' => $data['text_align'] ?? 'center',
            'text_position' => $data['text_position'] ?? 'bottom',
            'headline_size' => (int) ($data['headline_size'] ?? 48),
            'sub_size' => (int) ($data['sub_size'] ?? 26),
            'text_offset_y' => (int) ($data['text_offset_y'] ?? 0),
            'letter_spacing' => $data['letter_spacing'] ?? 'normal',
            'text_shadow' => (bool) ($data['text_shadow'] ?? true),
            'banner_style' => $data['banner_style'] ?? 'solid',
            'border_width' => (int) ($data['border_width'] ?? 22),
            'corner_radius' => (int) ($data['corner_radius'] ?? 0),
            'banner_opacity' => (int) ($data['banner_opacity'] ?? 88),
            'show_ornaments' => (bool) ($data['show_ornaments'] ?? true),
            'logo_position' => $data['logo_position'] ?? 'top_center',
            'logo_size' => (int) ($data['logo_size'] ?? 100),
            'watermark_slot' => $data['watermark_slot'] ?? 'none',
            'watermark_label' => $data['watermark_label'] ?? '',
        ];
    }

    /**
     * Fallback transparent PNG generator when no client canvas or PNG upload is supplied.
     */
    private function generateStudioFramePng(
        int $width,
        int $height,
        string $headline,
        string $dateLabel,
        string $borderColorHex,
        string $accentColorHex,
    ): string {
        $img = imagecreatetruecolor($width, $height);
        imagealphablending($img, false);
        imagesavealpha($img, true);

        $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefill($img, 0, 0, $transparent);
        imagealphablending($img, true);

        [$pr, $pg, $pb] = $this->hexToRgb($borderColorHex);
        [$ar, $ag, $ab] = $this->hexToRgb($accentColorHex);

        $borderColor = imagecolorallocatealpha($img, $pr, $pg, $pb, 10);
        $accentColor = imagecolorallocatealpha($img, $ar, $ag, $ab, 18);
        $bannerBg = imagecolorallocatealpha($img, $pr, $pg, $pb, 20);
        $white = imagecolorallocatealpha($img, 255, 255, 255, 0);

        imagesetthickness($img, 18);
        imagerectangle($img, 24, 24, $width - 25, $height - 25, $borderColor);
        imagesetthickness($img, 4);
        imagerectangle($img, 48, 48, $width - 49, $height - 49, $accentColor);

        imagefilledrectangle($img, 48, $height - 165, $width - 49, $height - 49, $bannerBg);

        $cleanHeadline = Str::limit(trim($headline), 42, '');
        $cleanDate = Str::limit(trim($dateLabel), 32, '');

        imagestring($img, 5, 84, $height - 135, $cleanHeadline, $white);
        if ($cleanDate !== '') {
            imagestring($img, 4, 84, $height - 98, $cleanDate, $accentColor);
        }

        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6) {
            return [180, 83, 9];
        }

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }
}
