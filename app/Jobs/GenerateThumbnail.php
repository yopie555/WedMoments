<?php

namespace App\Jobs;

use App\Models\Photo;
use App\Services\ImageProcessingService;
use App\Services\StorageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Generates or repairs missing thumbnail derivatives for an accepted photo.
 */
class GenerateThumbnail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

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
            ->with(['event', 'storageObject', 'framedObject', 'thumbnailObject'])
            ->find($this->photoId);

        if ($photo === null || $photo->event === null) {
            return;
        }

        if ($photo->thumbnailObject !== null && $storage->exists($photo->thumbnailObject->disk, $photo->thumbnailObject->object_key)) {
            return;
        }

        $source = $photo->framedObject ?? $photo->storageObject;
        if ($source === null) {
            return;
        }

        $bytes = $storage->getBytes($source);
        $thumb = $images->createThumbnail($bytes);

        $thumbKey = $storage->buildPhotoObjectKey(
            event: $photo->event,
            eventTime: $photo->captured_at ?? now(),
            variant: 'thumb',
            extension: $thumb['extension'],
        );

        $thumbObj = $storage->storeBytes(
            event: $photo->event,
            objectKey: $thumbKey,
            bytes: $thumb['bytes'],
            mimeType: $thumb['mime_type'],
            width: $thumb['width'],
            height: $thumb['height'],
        );

        $photo->forceFill(['thumbnail_object_id' => $thumbObj->getKey()])->save();
    }
}
