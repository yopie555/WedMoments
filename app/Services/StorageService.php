<?php

namespace App\Services;

use App\Models\Event;
use App\Models\StorageObject;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Manages object storage placement, hourly key structure, signed S3 URLs, verification, and cleanup.
 */
class StorageService
{
    public function activeDisk(): string
    {
        return (string) config('filesystems.default', 'local');
    }

    public function supportsDirectS3Uploads(): bool
    {
        $diskName = $this->activeDisk();
        $driver = config("filesystems.disks.{$diskName}.driver");

        return $driver === 's3' && filled(config("filesystems.disks.{$diskName}.bucket"));
    }

    public function buildPhotoObjectKey(
        Event $event,
        CarbonInterface $eventTime,
        string $variant,
        string $extension,
        ?string $uniqueId = null,
    ): string {
        $local = $eventTime->copy()->setTimezone($event->timezone);
        $id = $uniqueId ?? Str::ulid()->toBase32();

        return sprintf(
            'events/%d/%s/%s/%s/%s/%s-%s.%s',
            $event->getKey(),
            $local->format('Y'),
            $local->format('m'),
            $local->format('d'),
            $local->format('H'),
            $variant,
            $id,
            ltrim($extension, '.'),
        );
    }

    /**
     * Generate a short-lived signed PUT URL when using an S3-compatible disk.
     *
     * @return array{url: string, headers: array<string, mixed>, disk: string, object_key: string}|null
     */
    public function createPresignedUploadUrl(
        string $objectKey,
        string $mimeType,
        int $ttlMinutes = 10,
    ): ?array {
        if (! $this->supportsDirectS3Uploads()) {
            return null;
        }

        $diskName = $this->activeDisk();
        $disk = Storage::disk($diskName);

        if (! method_exists($disk, 'temporaryUploadUrl')) {
            return null;
        }

        $result = $disk->temporaryUploadUrl(
            $objectKey,
            now()->addMinutes($ttlMinutes),
            ['ContentType' => $mimeType],
        );

        return [
            'url' => $result['url'],
            'headers' => $result['headers'] ?? ['Content-Type' => $mimeType],
            'disk' => $diskName,
            'object_key' => $objectKey,
        ];
    }

    public function createSignedReadUrl(StorageObject $object, int $ttlMinutes = 15): ?string
    {
        $driver = config("filesystems.disks.{$object->disk}.driver");

        if ($driver !== 's3') {
            return null;
        }

        try {
            return Storage::disk($object->disk)->temporaryUrl(
                $object->object_key,
                now()->addMinutes($ttlMinutes),
            );
        } catch (\Throwable) {
            return null;
        }
    }

    public function storeBytes(
        Event $event,
        string $objectKey,
        string $bytes,
        string $mimeType,
        ?int $width = null,
        ?int $height = null,
        string $visibility = 'private',
    ): StorageObject {
        $diskName = $this->activeDisk();
        $disk = Storage::disk($diskName);

        $written = $disk->put($objectKey, $bytes, ['visibility' => $visibility]);
        if (! $written || ! $disk->exists($objectKey)) {
            throw new RuntimeException("Failed to persist object at key [{$objectKey}].");
        }

        $actualSize = $disk->size($objectKey);

        return StorageObject::query()->create([
            'tenant_id' => $event->tenant_id,
            'event_id' => $event->getKey(),
            'disk' => $diskName,
            'object_key' => $objectKey,
            'mime_type' => $mimeType,
            'size_bytes' => $actualSize ?: strlen($bytes),
            'width' => $width,
            'height' => $height,
            'checksum_sha256' => hash('sha256', $bytes),
            'visibility' => $visibility,
            'verified_at' => now(),
        ]);
    }

    public function exists(string $diskName, string $objectKey): bool
    {
        return Storage::disk($diskName)->exists($objectKey);
    }

    public function getBytes(StorageObject $object): string
    {
        $disk = Storage::disk($object->disk);

        if (! $disk->exists($object->object_key)) {
            throw new RuntimeException("Storage object missing: [{$object->object_key}].");
        }

        return (string) $disk->get($object->object_key);
    }

    public function getBytesFromDisk(string $diskName, string $objectKey): string
    {
        $disk = Storage::disk($diskName);

        if (! $disk->exists($objectKey)) {
            throw new RuntimeException("Storage object missing: [{$objectKey}].");
        }

        return (string) $disk->get($objectKey);
    }

    public function deleteKeyQuietly(string $diskName, string $objectKey): void
    {
        try {
            Storage::disk($diskName)->delete($objectKey);
        } catch (\Throwable) {
            // Best-effort cleanup.
        }
    }

    public function deleteQuietly(?StorageObject $object): void
    {
        if ($object === null) {
            return;
        }

        $this->deleteKeyQuietly($object->disk, $object->object_key);
        $object->delete();
    }
}
