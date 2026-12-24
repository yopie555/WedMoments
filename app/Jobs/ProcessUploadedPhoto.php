<?php

namespace App\Jobs;

use App\Models\Photo;
use App\Services\ImageProcessingService;
use App\Services\StorageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Verifies uploaded photo storage integrity and ensures framed + thumbnail derivatives exist.
 */
class ProcessUploadedPhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 90;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly int $photoId,
    ) {}

    public function handle(StorageService $storage, ImageProcessingService $images): void
    {
        $photo = Photo::query()
            ->with(['event', 'template.overlayObject', 'storageObject', 'framedObject', 'thumbnailObject'])
            ->find($this->photoId);

        if ($photo === null || $photo->event === null || $photo->storageObject === null) {
            return;
        }

        if ($photo->storageObject->verified_at === null && $storage->exists($photo->storageObject->disk, $photo->storageObject->object_key)) {
            $photo->storageObject->forceFill(['verified_at' => now()])->save();
        }

        if ($photo->template !== null && $photo->template->overlayObject !== null && $photo->framedObject === null) {
            $originalBytes = $storage->getBytes($photo->storageObject);
            $overlayBytes = $storage->getBytes($photo->template->overlayObject);
            $framed = $images->applyFrameOverlay($originalBytes, $overlayBytes);

            $framedKey = $storage->buildPhotoObjectKey(
                event: $photo->event,
                eventTime: $photo->captured_at ?? now(),
                variant: 'framed',
                extension: $framed['extension'],
            );

            $framedObj = $storage->storeBytes(
                event: $photo->event,
                objectKey: $framedKey,
                bytes: $framed['bytes'],
                mimeType: $framed['mime_type'],
                width: $framed['width'],
                height: $framed['height'],
            );

            $photo->forceFill(['framed_object_id' => $framedObj->getKey()])->save();
        }

        if ($photo->thumbnailObject === null) {
            GenerateThumbnail::dispatchSync($photo->getKey());
        }
    }
}
