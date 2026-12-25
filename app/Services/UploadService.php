<?php

namespace App\Services;

use App\Enums\GuestSessionStatus;
use App\Enums\ModerationMode;
use App\Enums\PhotoStatus;
use App\Enums\UploadStatus;
use App\Events\PhotoPublishedToGallery;
use App\Models\Event;
use App\Models\GuestSession;
use App\Models\Photo;
use App\Models\PhotoUpload;
use App\Models\StorageObject;
use App\Models\Template;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Handles server-authoritative photo validation, atomic quota enforcement, idempotency, and storage cleanup.
 */
class UploadService
{
    private const MAX_FILE_BYTES = 15 * 1024 * 1024; // 15 MB

    public function __construct(
        private readonly StorageService $storage,
        private readonly ImageProcessingService $images,
        private readonly SubscriptionService $subscriptions,
    ) {}

    /**
     * Upload a guest photo with atomic quota locking, idempotency, and rollback cleanup.
     *
     * @param  array{crop_mode?: string, zoom?: float, offset_x?: float, offset_y?: float}  $frameCrop
     * @return array{photo: Photo, session: GuestSession, duplicate: bool}
     */
    public function uploadForSession(
        Event $event,
        GuestSession $session,
        UploadedFile $file,
        string $idempotencyKey,
        ?int $templateId = null,
        ?string $caption = null,
        array $frameCrop = [],
    ): array {
        $event->loadMissing('setting');

        if (! $event->isAcceptingGuests()) {
            throw ValidationException::withMessages([
                'photo' => 'This event is not currently accepting uploads.',
            ]);
        }

        if ($session->event_id !== $event->getKey()) {
            throw ValidationException::withMessages([
                'session' => 'Session does not belong to this event.',
            ]);
        }

        $cleanKey = Str::limit(trim($idempotencyKey), 128, '');
        if ($cleanKey === '') {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Upload idempotency key is required.',
            ]);
        }

        // Fast idempotency check before touching files or quota
        $existingAccepted = PhotoUpload::query()
            ->where('guest_session_id', $session->getKey())
            ->where('idempotency_key', $cleanKey)
            ->where('status', UploadStatus::Accepted->value)
            ->first();

        if ($existingAccepted !== null && $existingAccepted->photo_id !== null) {
            $existingPhoto = Photo::query()->findOrFail($existingAccepted->photo_id);

            return [
                'photo' => $existingPhoto,
                'session' => $session->fresh(),
                'duplicate' => true,
            ];
        }

        // Validate file size & actual binary image content BEFORE reserving/consuming quota
        $bytes = @file_get_contents($file->getRealPath());
        if ($bytes === false || $bytes === '') {
            $this->recordRejectedUpload($event, $session, $cleanKey, $file, 'EMPTY_FILE', 'Uploaded file is empty.');
            throw ValidationException::withMessages(['photo' => 'Uploaded file could not be read.']);
        }

        if (strlen($bytes) > self::MAX_FILE_BYTES) {
            $this->recordRejectedUpload($event, $session, $cleanKey, $file, 'FILE_TOO_LARGE', 'File exceeds 15 MB limit.');
            throw ValidationException::withMessages(['photo' => 'Photo must be 15 MB or smaller.']);
        }

        $event->loadMissing('tenant');
        if ($event->tenant !== null && ! $this->subscriptions->hasStorageHeadroom($event->tenant, strlen($bytes))) {
            $this->recordRejectedUpload($event, $session, $cleanKey, $file, 'TENANT_STORAGE_FULL', 'Event workspace storage limit reached.');
            throw ValidationException::withMessages(['photo' => 'Event storage allowance reached. Please notify the organizer.']);
        }

        try {
            $meta = $this->images->inspectBinary($bytes);
        } catch (Throwable $e) {
            $this->recordRejectedUpload($event, $session, $cleanKey, $file, 'INVALID_IMAGE', $e->getMessage());
            throw ValidationException::withMessages(['photo' => $e->getMessage()]);
        }

        if ($meta['width'] < 100 || $meta['height'] < 100) {
            $this->recordRejectedUpload($event, $session, $cleanKey, $file, 'DIMENSIONS_TOO_SMALL', 'Image must be at least 100x100 pixels.');
            throw ValidationException::withMessages(['photo' => 'Photo dimensions must be at least 100x100 pixels.']);
        }

        // Validate template belongs to this event and is published (when templates table exists in Phase 4)
        $resolvedTemplate = null;
        if ($templateId !== null && class_exists(Template::class)) {
            $resolvedTemplate = Template::query()
                ->whereKey($templateId)
                ->where('event_id', $event->getKey())
                ->where('is_published', true)
                ->first();

            if ($resolvedTemplate === null) {
                throw ValidationException::withMessages(['template_id' => 'Selected frame template is not available for this event.']);
            }
        } elseif ($event->setting?->require_frame && class_exists(Template::class)) {
            $hasPublishedTemplates = Template::query()
                ->where('event_id', $event->getKey())
                ->where('is_published', true)
                ->exists();

            if ($hasPublishedTemplates) {
                throw ValidationException::withMessages(['template_id' => 'Please select a photo frame before uploading.']);
            }
        }

        /** @var array<int, StorageObject> $createdObjects */
        $createdObjects = [];

        try {
            $result = DB::transaction(function () use (
                $event,
                $session,
                $file,
                $cleanKey,
                $bytes,
                $meta,
                $resolvedTemplate,
                $caption,
                $frameCrop,
                &$createdObjects,
            ): array {
                /** @var GuestSession $lockedSession */
                $lockedSession = GuestSession::query()
                    ->whereKey($session->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                // Re-check idempotency inside lock in case of concurrent retry
                $lockedUpload = PhotoUpload::query()
                    ->where('guest_session_id', $lockedSession->getKey())
                    ->where('idempotency_key', $cleanKey)
                    ->first();

                if ($lockedUpload !== null && $lockedUpload->status === UploadStatus::Accepted && $lockedUpload->photo_id !== null) {
                    return [
                        'photo' => Photo::query()->findOrFail($lockedUpload->photo_id),
                        'session' => $lockedSession,
                        'duplicate' => true,
                    ];
                }

                if ($lockedSession->expires_at !== null && $lockedSession->expires_at->isPast()) {
                    $lockedSession->forceFill(['status' => GuestSessionStatus::Expired->value])->save();
                    throw ValidationException::withMessages([
                        'session' => 'Your guest session has expired.',
                    ]);
                }

                if ($lockedSession->status === GuestSessionStatus::Revoked) {
                    throw ValidationException::withMessages([
                        'session' => 'Your guest session has been revoked by the organizer.',
                    ]);
                }

                if ($lockedSession->status === GuestSessionStatus::Exhausted || $lockedSession->photo_count >= $lockedSession->photo_limit) {
                    if ($lockedSession->status !== GuestSessionStatus::Exhausted) {
                        $lockedSession->forceFill(['status' => GuestSessionStatus::Exhausted->value])->save();
                    }

                    throw ValidationException::withMessages([
                        'photo' => "Upload limit reached ({$lockedSession->photo_count} / {$lockedSession->photo_limit} photos used).",
                    ]);
                }

                $timeInfo = $this->images->extractCaptureTime($bytes, $event);
                $uploadedAt = now();
                $photoUuid = Str::ulid()->toBase32();

                // 1. Store original image
                $originalKey = $this->storage->buildPhotoObjectKey(
                    event: $event,
                    eventTime: $timeInfo['captured_at'],
                    variant: 'photo',
                    extension: $meta['extension'],
                    uniqueId: $photoUuid,
                );

                $originalObj = $this->storage->storeBytes(
                    event: $event,
                    objectKey: $originalKey,
                    bytes: $bytes,
                    mimeType: $meta['mime_type'],
                    width: $meta['width'],
                    height: $meta['height'],
                );
                $createdObjects[] = $originalObj;

                // 2. Apply twibbon frame and/or WO marketing watermark
                $framedObj = null;
                $thumbSourceBytes = $bytes;
                $renderedBytes = null;
                $renderedMeta = null;

                if ($resolvedTemplate !== null && $resolvedTemplate->overlayObject !== null) {
                    $overlayBytes = $this->storage->getBytes($resolvedTemplate->overlayObject);
                    $framed = $this->images->applyFrameOverlay($bytes, $overlayBytes, $frameCrop);
                    $renderedBytes = $framed['bytes'];
                    $renderedMeta = $framed;
                }

                $event->loadMissing('tenant');
                $tenant = $event->tenant;
                if (
                    $tenant !== null
                    && $tenant->hasActiveWatermark()
                    && filled($tenant->watermark_disk)
                    && filled($tenant->watermark_path)
                    && $this->storage->exists($tenant->watermark_disk, $tenant->watermark_path)
                ) {
                    $wmBytes = $this->storage->getBytesFromDisk($tenant->watermark_disk, $tenant->watermark_path);
                    $wmConfig = $tenant->watermarkConfig();
                    $templateSlot = $resolvedTemplate?->config['watermark_slot'] ?? null;
                    if (is_string($templateSlot) && in_array($templateSlot, ['bottom-right', 'bottom-left', 'top-right', 'top-left', 'bottom-center'], true)) {
                        $wmConfig['position'] = $templateSlot;
                    }

                    $watermarked = $this->images->applyWatermark(
                        $renderedBytes ?? $bytes,
                        $wmBytes,
                        $wmConfig,
                        orientBase: $renderedBytes === null,
                    );
                    $renderedBytes = $watermarked['bytes'];
                    $renderedMeta = $watermarked;
                }

                if ($renderedBytes !== null && $renderedMeta !== null) {
                    $framedKey = $this->storage->buildPhotoObjectKey(
                        event: $event,
                        eventTime: $timeInfo['captured_at'],
                        variant: 'framed',
                        extension: $renderedMeta['extension'],
                        uniqueId: $photoUuid,
                    );

                    $framedObj = $this->storage->storeBytes(
                        event: $event,
                        objectKey: $framedKey,
                        bytes: $renderedBytes,
                        mimeType: $renderedMeta['mime_type'],
                        width: $renderedMeta['width'],
                        height: $renderedMeta['height'],
                    );
                    $createdObjects[] = $framedObj;
                    $thumbSourceBytes = $renderedBytes;
                }

                // 3. Create thumbnail derivative
                $thumb = $this->images->createThumbnail($thumbSourceBytes);
                $thumbKey = $this->storage->buildPhotoObjectKey(
                    event: $event,
                    eventTime: $timeInfo['captured_at'],
                    variant: 'thumb',
                    extension: $thumb['extension'],
                    uniqueId: $photoUuid,
                );

                $thumbObj = $this->storage->storeBytes(
                    event: $event,
                    objectKey: $thumbKey,
                    bytes: $thumb['bytes'],
                    mimeType: $thumb['mime_type'],
                    width: $thumb['width'],
                    height: $thumb['height'],
                );
                $createdObjects[] = $thumbObj;

                $initialStatus = ($event->setting?->moderation_mode ?? ModerationMode::AutoPublish) === ModerationMode::AutoPublish
                    ? PhotoStatus::Approved
                    : PhotoStatus::Pending;

                $photo = Photo::query()->create([
                    'tenant_id' => $event->tenant_id,
                    'event_id' => $event->getKey(),
                    'guest_session_id' => $lockedSession->getKey(),
                    'guest_name' => $lockedSession->guest_name,
                    'guest_name_normalized' => $lockedSession->guest_name_normalized,
                    'template_id' => $resolvedTemplate?->getKey(),
                    'storage_object_id' => $originalObj->getKey(),
                    'framed_object_id' => $framedObj?->getKey(),
                    'thumbnail_object_id' => $thumbObj->getKey(),
                    'captured_at' => $timeInfo['captured_at']->utc(),
                    'uploaded_at' => $uploadedAt,
                    'timezone' => $event->timezone,
                    'event_hour_bucket' => $timeInfo['hour_bucket'],
                    'time_source' => $timeInfo['time_source'],
                    'status' => $initialStatus->value,
                    'caption' => $caption !== null ? Str::limit(trim($caption), 280, '') : null,
                ]);

                PhotoUpload::query()->updateOrCreate(
                    [
                        'guest_session_id' => $lockedSession->getKey(),
                        'idempotency_key' => $cleanKey,
                    ],
                    [
                        'event_id' => $event->getKey(),
                        'status' => UploadStatus::Accepted->value,
                        'original_filename' => Str::limit($file->getClientOriginalName(), 255, ''),
                        'mime_type' => $meta['mime_type'],
                        'size_bytes' => strlen($bytes),
                        'photo_id' => $photo->getKey(),
                        'error_code' => null,
                        'error_message' => null,
                    ],
                );

                $newCount = $lockedSession->photo_count + 1;
                $newStatus = $newCount >= $lockedSession->photo_limit
                    ? GuestSessionStatus::Exhausted
                    : GuestSessionStatus::Active;

                $lockedSession->forceFill([
                    'photo_count' => $newCount,
                    'status' => $newStatus->value,
                    'last_activity_at' => $uploadedAt,
                ])->save();

                return [
                    'photo' => $photo,
                    'session' => $lockedSession->fresh(),
                    'duplicate' => false,
                ];
            });

            if (
                ! $result['duplicate']
                && $result['photo']->status === PhotoStatus::Approved
                && ($event->setting?->live_gallery_enabled ?? true)
            ) {
                event(new PhotoPublishedToGallery($event, $result['photo']));
            }

            return $result;
        } catch (Throwable $e) {
            foreach ($createdObjects as $obj) {
                $this->storage->deleteQuietly($obj);
            }

            throw $e;
        }
    }

    /**
     * Prepare a short-lived signed S3 PUT URL when direct object storage uploads are enabled.
     * Does NOT consume quota until finalizeDirectUpload succeeds.
     *
     * @return array<string, mixed>
     */
    public function presignForSession(
        Event $event,
        GuestSession $session,
        string $mimeType,
        int $sizeBytes,
        string $idempotencyKey,
    ): array {
        if (! $event->isAcceptingGuests()) {
            throw ValidationException::withMessages(['photo' => 'This event is not currently accepting uploads.']);
        }

        if ($session->event_id !== $event->getKey() || ! $session->canUpload()) {
            throw ValidationException::withMessages(['session' => 'Guest session cannot upload.']);
        }

        if ($sizeBytes <= 0 || $sizeBytes > self::MAX_FILE_BYTES) {
            throw ValidationException::withMessages(['size_bytes' => 'Photo must be between 1 byte and 15 MB.']);
        }

        $extension = match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw ValidationException::withMessages(['mime_type' => 'Unsupported image type.']),
        };

        $objectKey = $this->storage->buildPhotoObjectKey(
            event: $event,
            eventTime: now($event->timezone),
            variant: 'photo',
            extension: $extension,
        );

        $presigned = $this->storage->createPresignedUploadUrl($objectKey, $mimeType);

        if ($presigned === null) {
            return [
                'mode' => 'direct_server',
                'idempotency_key' => $idempotencyKey,
            ];
        }

        return [
            'mode' => 'presigned_s3',
            'idempotency_key' => $idempotencyKey,
            ...$presigned,
        ];
    }

    /**
     * Finalize a direct-to-object-storage upload after verifying object existence, image integrity, and atomic quota.
     *
     * @return array{photo: Photo, session: GuestSession, duplicate: bool}
     */
    public function finalizeDirectUpload(
        Event $event,
        GuestSession $session,
        string $diskName,
        string $objectKey,
        string $idempotencyKey,
        ?int $templateId = null,
        ?string $caption = null,
    ): array {
        if (! str_starts_with($objectKey, "events/{$event->getKey()}/")) {
            throw ValidationException::withMessages(['object_key' => 'Invalid object key for this event.']);
        }

        if (! $this->storage->exists($diskName, $objectKey)) {
            throw ValidationException::withMessages(['object_key' => 'Uploaded object could not be found in storage.']);
        }

        $bytes = $this->storage->getBytesFromDisk($diskName, $objectKey);
        if (strlen($bytes) > self::MAX_FILE_BYTES) {
            $this->storage->deleteKeyQuietly($diskName, $objectKey);
            throw ValidationException::withMessages(['object_key' => 'Uploaded object exceeds 15 MB limit.']);
        }

        $meta = $this->images->inspectBinary($bytes);
        $tmp = tempnam(sys_get_temp_dir(), 'wm_s3_');
        if ($tmp === false) {
            throw new \RuntimeException('Unable to allocate temporary verification file.');
        }

        try {
            file_put_contents($tmp, $bytes);
            $uploadedFile = new UploadedFile($tmp, basename($objectKey), $meta['mime_type'], null, true);
            $result = $this->uploadForSession($event, $session, $uploadedFile, $idempotencyKey, $templateId, $caption);
            $this->storage->deleteKeyQuietly($diskName, $objectKey);

            return $result;
        } finally {
            @unlink($tmp);
        }
    }

    private function recordRejectedUpload(
        Event $event,
        GuestSession $session,
        string $idempotencyKey,
        UploadedFile $file,
        string $errorCode,
        string $errorMessage,
    ): void {
        PhotoUpload::query()->updateOrCreate(
            [
                'guest_session_id' => $session->getKey(),
                'idempotency_key' => $idempotencyKey,
            ],
            [
                'event_id' => $event->getKey(),
                'status' => UploadStatus::Rejected->value,
                'error_code' => $errorCode,
                'error_message' => Str::limit($errorMessage, 255, ''),
                'original_filename' => Str::limit($file->getClientOriginalName(), 255, ''),
                'mime_type' => $file->getClientMimeType(),
                'size_bytes' => $file->getSize() ?: 0,
            ],
        );
    }
}
