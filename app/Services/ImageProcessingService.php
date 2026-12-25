<?php

namespace App\Services;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Intervention\Image\Alignment;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use RuntimeException;

/**
 * Validates image payloads, extracts EXIF capture timestamps, creates thumbnails, and composites twibbon frames.
 */
class ImageProcessingService
{
    private ImageManager $manager;

    public function __construct()
    {
        $this->manager = ImageManager::usingDriver(Driver::class);
    }

    /**
     * @return array{width: int, height: int, mime_type: string, extension: string}
     */
    public function inspectBinary(string $bytes): array
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false || empty($info[0]) || empty($info[1])) {
            throw new RuntimeException('Uploaded file is not a valid image.');
        }

        $mime = $info['mime'] ?? '';
        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new RuntimeException('Unsupported image format. Please upload JPEG, PNG, or WebP.'),
        };

        return [
            'width' => (int) $info[0],
            'height' => (int) $info[1],
            'mime_type' => $mime,
            'extension' => $extension,
        ];
    }

    /**
     * Extract reliable capture time in the event's configured timezone, falling back to server upload time.
     *
     * @return array{captured_at: CarbonImmutable, time_source: string, hour_bucket: string}
     */
    public function extractCaptureTime(string $bytes, Event $event): array
    {
        $timezone = $event->timezone ?: 'Asia/Jakarta';
        $now = CarbonImmutable::now($timezone);

        $captured = null;
        $source = 'upload';

        if (function_exists('exif_read_data')) {
            $tmp = tempnam(sys_get_temp_dir(), 'wm_exif_');
            if ($tmp !== false) {
                try {
                    file_put_contents($tmp, $bytes);
                    $exif = @exif_read_data($tmp, 'EXIF', true);
                    $rawDate = $exif['EXIF']['DateTimeOriginal']
                        ?? $exif['EXIF']['DateTimeDigitized']
                        ?? $exif['IFD0']['DateTime']
                        ?? null;

                    if (is_string($rawDate) && preg_match('/^\d{4}:\d{2}:\d{2} \d{2}:\d{2}:\d{2}$/', $rawDate) === 1) {
                        $parsed = CarbonImmutable::createFromFormat('Y:m:d H:i:s', $rawDate, $timezone);
                        if ($parsed !== false && $parsed->year >= 2000 && $parsed->lessThanOrEqualTo($now->addDay())) {
                            $captured = $parsed;
                            $source = 'exif';
                        }
                    }
                } catch (\Throwable) {
                    $captured = null;
                } finally {
                    @unlink($tmp);
                }
            }
        }

        $finalTime = $captured ?? $now;

        return [
            'captured_at' => $finalTime,
            'time_source' => $source,
            'hour_bucket' => $finalTime->setTimezone($timezone)->format('Y-m-d-H'),
        ];
    }

    /**
     * Normalize orientation, resize within max dimension, and encode JPEG bytes.
     *
     * @return array{bytes: string, width: int, height: int, mime_type: string, extension: string}
     */
    public function createThumbnail(string $bytes, int $maxEdge = 640): array
    {
        $image = $this->decodeAndOrient($bytes);
        $image->scaleDown(width: $maxEdge, height: $maxEdge);

        $encoded = $image->encodeUsingFormat(Format::JPEG, quality: 82);

        return [
            'bytes' => (string) $encoded,
            'width' => $image->width(),
            'height' => $image->height(),
            'mime_type' => 'image/jpeg',
            'extension' => 'jpg',
        ];
    }

    /**
     * Composite a transparent PNG twibbon overlay over the guest photo with optional pan/zoom/rotate/filter/fit alignment.
     *
     * @param  array{crop_mode?: string, zoom?: float, offset_x?: float, offset_y?: float, rotate?: float, filter?: string}  $frameCrop
     * @return array{bytes: string, width: int, height: int, mime_type: string, extension: string}
     */
    public function applyFrameOverlay(string $photoBytes, string $overlayPngBytes, array $frameCrop = []): array
    {
        $base = $this->decodeAndOrient($photoBytes);
        $overlay = $this->manager->decodeBinary($overlayPngBytes);

        $overlayWidth = max(1, $overlay->width());
        $overlayHeight = max(1, $overlay->height());

        $maxEdge = 1440;
        $scaleLimit = min(1.0, $maxEdge / max($overlayWidth, $overlayHeight));
        $targetWidth = max(1, (int) round($overlayWidth * $scaleLimit));
        $targetHeight = max(1, (int) round($overlayHeight * $scaleLimit));

        $cropMode = ($frameCrop['crop_mode'] ?? 'cover') === 'contain' ? 'contain' : 'cover';
        $zoom = max(1.0, min(3.0, (float) ($frameCrop['zoom'] ?? 1.0)));
        $offsetX = max(-1.0, min(1.0, (float) ($frameCrop['offset_x'] ?? 0.0)));
        $offsetY = max(-1.0, min(1.0, (float) ($frameCrop['offset_y'] ?? 0.0)));
        $rotate = max(-180.0, min(180.0, (float) ($frameCrop['rotate'] ?? 0.0)));
        $filter = (string) ($frameCrop['filter'] ?? 'none');

        $this->applyPhotoFilter($base, $filter);

        if (abs($rotate) > 0.01) {
            $base->rotate($rotate, 'rgba(0, 0, 0, 0)');
        }

        $srcWidth = max(1, $base->width());
        $srcHeight = max(1, $base->height());

        $baseScale = $cropMode === 'contain'
            ? min($targetWidth / $srcWidth, $targetHeight / $srcHeight)
            : max($targetWidth / $srcWidth, $targetHeight / $srcHeight);

        $appliedScale = $baseScale * $zoom;
        $scaledWidth = max(1, (int) round($srcWidth * $appliedScale));
        $scaledHeight = max(1, (int) round($srcHeight * $appliedScale));

        $slackX = max(0.0, ($scaledWidth - $targetWidth) / 2);
        $slackY = max(0.0, ($scaledHeight - $targetHeight) / 2);

        $posX = (int) round(($targetWidth - $scaledWidth) / 2 + ($offsetX * $slackX));
        $posY = (int) round(($targetHeight - $scaledHeight) / 2 + ($offsetY * $slackY));

        $canvas = $this->manager->createImage($targetWidth, $targetHeight);

        if ($scaledWidth < $targetWidth || $scaledHeight < $targetHeight || abs($rotate) > 0.01) {
            $backdrop = $this->decodeAndOrient($photoBytes);
            $this->applyPhotoFilter($backdrop, $filter);
            $backdrop->cover($targetWidth, $targetHeight)->blur(18)->brightness(-30);
            $canvas->insert($backdrop, 0, 0, Alignment::TOP_LEFT);
        }

        $base->resize(width: $scaledWidth, height: $scaledHeight);
        $canvas->insert($base, $posX, $posY, Alignment::TOP_LEFT);

        if ($overlayWidth !== $targetWidth || $overlayHeight !== $targetHeight) {
            $overlay->resize(width: $targetWidth, height: $targetHeight);
        }

        $canvas->insert($overlay, 0, 0, Alignment::TOP_LEFT);

        $encoded = $canvas->encodeUsingFormat(Format::JPEG, quality: 90);

        return [
            'bytes' => (string) $encoded,
            'width' => $canvas->width(),
            'height' => $canvas->height(),
            'mime_type' => 'image/jpeg',
            'extension' => 'jpg',
        ];
    }

    /**
     * Composite the WO organizer marketing watermark onto a photo at the configured corner/slot.
     *
     * @param  array{position?: string, opacity?: int, scale?: int}  $settings
     * @return array{bytes: string, width: int, height: int, mime_type: string, extension: string}
     */
    public function applyWatermark(string $photoBytes, string $watermarkBytes, array $settings = [], bool $orientBase = true): array
    {
        $base = $orientBase ? $this->decodeAndOrient($photoBytes) : $this->manager->decodeBinary($photoBytes);
        $base->scaleDown(width: 1600, height: 1600);

        $watermark = $this->manager->decodeBinary($watermarkBytes);
        $scalePct = max(8, min(35, (int) ($settings['scale'] ?? 18)));
        $opacity = max(15, min(100, (int) ($settings['opacity'] ?? 75)));
        $position = (string) ($settings['position'] ?? 'bottom-right');

        $targetWmWidth = max(32, (int) round($base->width() * ($scalePct / 100)));
        $maxWmHeight = max(24, (int) round($base->height() * 0.28));
        $watermark->scale(width: $targetWmWidth);
        if ($watermark->height() > $maxWmHeight) {
            $watermark->scaleDown(height: $maxWmHeight);
        }

        $alignment = match ($position) {
            'bottom-left' => Alignment::BOTTOM_LEFT,
            'top-right' => Alignment::TOP_RIGHT,
            'top-left' => Alignment::TOP_LEFT,
            'bottom-center' => Alignment::BOTTOM_CENTER,
            default => Alignment::BOTTOM_RIGHT,
        };

        $padX = $position === 'bottom-center' ? 0 : max(16, (int) round($base->width() * 0.03));
        $padY = max(16, (int) round($base->height() * 0.03));

        $base->insert($watermark, $padX, $padY, $alignment, transparency: $opacity / 100);

        $encoded = $base->encodeUsingFormat(Format::JPEG, quality: 90);

        return [
            'bytes' => (string) $encoded,
            'width' => $base->width(),
            'height' => $base->height(),
            'mime_type' => 'image/jpeg',
            'extension' => 'jpg',
        ];
    }

    private function applyPhotoFilter(ImageInterface $image, string $filter): void
    {
        match ($filter) {
            'bw' => $image->grayscale()->contrast(8),
            'warm' => $image->colorize(12, 4, -8)->brightness(3),
            'vintage' => $image->colorize(10, 6, -12)->contrast(-8)->brightness(4),
            'bright' => $image->brightness(10)->contrast(6),
            default => null,
        };
    }

    private function decodeAndOrient(string $bytes): ImageInterface
    {
        $image = $this->manager->decodeBinary($bytes);
        $image->orient();

        return $image;
    }
}
