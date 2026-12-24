<?php

namespace App\Jobs;

use App\Enums\PhotoStatus;
use App\Models\AlbumExport;
use App\Services\StorageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Generates a ZIP album archive in a bounded background job without blocking web requests.
 */
class ExportEventAlbum implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(
        public readonly int $albumExportId,
    ) {}

    public function handle(StorageService $storage): void
    {
        $export = AlbumExport::query()->with('event')->find($this->albumExportId);

        if ($export === null || $export->event === null) {
            return;
        }

        $export->forceFill(['status' => 'processing'])->save();

        $event = $export->event;
        $tmpZip = tempnam(sys_get_temp_dir(), 'wm_zip_');
        if ($tmpZip === false) {
            throw new RuntimeException('Could not allocate temporary ZIP file.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($tmpZip, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
                throw new RuntimeException('Failed to open ZIP archive for writing.');
            }

            $count = 0;

            $event->photos()
                ->with(['framedObject', 'storageObject'])
                ->where('status', PhotoStatus::Approved->value)
                ->orderBy('event_hour_bucket')
                ->orderBy('id')
                ->chunk(50, function ($photos) use ($zip, $storage, &$count): void {
                    foreach ($photos as $photo) {
                        $obj = $photo->framedObject ?? $photo->storageObject;
                        if ($obj === null || ! $storage->exists($obj->disk, $obj->object_key)) {
                            continue;
                        }

                        $safeGuest = Str::slug($photo->guest_name) ?: 'guest';
                        $ext = $obj->mime_type === 'image/png' ? 'png' : 'jpg';
                        $entryName = "{$photo->event_hour_bucket}/{$safeGuest}-{$photo->getKey()}.{$ext}";

                        $zip->addFromString($entryName, $storage->getBytes($obj));
                        $count++;
                    }
                });

            $zip->close();

            if ($count === 0) {
                $export->forceFill([
                    'status' => 'failed',
                    'photo_count' => 0,
                    'error_message' => 'No approved photos available to export.',
                ])->save();

                return;
            }

            $zipBytes = (string) file_get_contents($tmpZip);
            $objectKey = sprintf('events/%d/exports/album-%s.zip', $event->getKey(), Str::ulid()->toBase32());

            $storageObj = $storage->storeBytes(
                event: $event,
                objectKey: $objectKey,
                bytes: $zipBytes,
                mimeType: 'application/zip',
            );

            $export->forceFill([
                'status' => 'ready',
                'photo_count' => $count,
                'storage_object_id' => $storageObj->getKey(),
                'expires_at' => now()->addDays(7),
                'error_message' => null,
            ])->save();
        } catch (Throwable $e) {
            $export->forceFill([
                'status' => 'failed',
                'error_message' => Str::limit($e->getMessage(), 250, ''),
            ])->save();

            throw $e;
        } finally {
            @unlink($tmpZip);
        }
    }
}
