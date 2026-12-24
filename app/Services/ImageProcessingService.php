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
     * Composite a transparent PNG twibbon overlay over the guest photo without distorting the frame's aspect ratio.
     *
     * @return array{bytes: string, width: int, height: int, mime_type: string, extension: string}
     */
    public function applyFrameOverlay(string $photoBytes, string $overlayPngBytes): array
    {
        $base = $this->decodeAndOrient($photoBytes);
        $overlay = $this->manager->decodeBinary($overlayPngBytes);

        $overlayWidth = max(1, $overlay->width());
        $overlayHeight = max(1, $overlay->height());

        $maxEdge = 1440;
        $scale = min(1.0, $maxEdge / max($overlayWidth, $overlayHeight));
        $targetWidth = max(1, (int) round($overlayWidth * $scale));
        $targetHeight = max(1, (int) round($overlayHeight * $scale));

        $base->cover($targetWidth, $targetHeight);

        if ($overlayWidth !== $targetWidth || $overlayHeight !== $targetHeight) {
            $overlay->resize(width: $targetWidth, height: $targetHeight);
        }

        $base->insert($overlay, 0, 0, Alignment::TOP_LEFT);

        $encoded = $base->encodeUsingFormat(Format::JPEG, quality: 90);

        return [
            'bytes' => (string) $encoded,
            'width' => $base->width(),
            'height' => $base->height(),
            'mime_type' => 'image/jpeg',
            'extension' => 'jpg',
        ];
    }

    private function decodeAndOrient(string $bytes): ImageInterface
    {
        $image = $this->manager->decodeBinary($bytes);
        $image->orient();

        return $image;
    }
}
