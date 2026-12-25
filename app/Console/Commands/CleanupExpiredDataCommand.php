<?php

namespace App\Console\Commands;

use App\Enums\EventStatus;
use App\Enums\GuestSessionStatus;
use App\Enums\PhotoStatus;
use App\Models\AlbumExport;
use App\Models\EventSetting;
use App\Models\GuestSession;
use App\Models\Photo;
use App\Services\StorageService;
use Illuminate\Console\Command;

class CleanupExpiredDataCommand extends Command
{
    protected $signature = 'wedmoments:cleanup-expired';

    protected $description = 'Mark expired guest sessions, purge expired ZIP album exports, and enforce event photo retention.';

    public function handle(StorageService $storage): int
    {
        $expiredSessions = GuestSession::query()
            ->whereIn('status', [GuestSessionStatus::Active->value, GuestSessionStatus::Exhausted->value])
            ->where('expires_at', '<=', now())
            ->update(['status' => GuestSessionStatus::Expired->value]);

        $purgedExports = 0;
        AlbumExport::query()
            ->with('storageObject')
            ->where('status', 'ready')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById(50, function ($exports) use ($storage, &$purgedExports): void {
                foreach ($exports as $export) {
                    $storage->deleteQuietly($export->storageObject);
                    $export->delete();
                    $purgedExports++;
                }
            });

        $purgedPhotos = 0;
        EventSetting::query()
            ->with('event')
            ->whereNotNull('retention_days')
            ->chunkById(50, function ($settings) use ($storage, &$purgedPhotos): void {
                foreach ($settings as $setting) {
                    $event = $setting->event;
                    if ($event === null || $setting->retention_days === null) {
                        continue;
                    }

                    $anchor = $event->ends_at ?? $event->event_date?->endOfDay() ?? $event->created_at;
                    if ($anchor === null || ! $anchor->copy()->addDays((int) $setting->retention_days)->isPast()) {
                        continue;
                    }

                    Photo::query()
                        ->with(['storageObject', 'framedObject', 'thumbnailObject'])
                        ->where('event_id', $event->getKey())
                        ->where('status', '!=', PhotoStatus::Deleted->value)
                        ->chunkById(100, function ($photos) use ($storage, &$purgedPhotos): void {
                            foreach ($photos as $photo) {
                                $objects = array_filter([
                                    $photo->storageObject,
                                    $photo->framedObject,
                                    $photo->thumbnailObject,
                                ]);

                                $photo->forceFill([
                                    'status' => PhotoStatus::Deleted->value,
                                    'storage_object_id' => null,
                                    'framed_object_id' => null,
                                    'thumbnail_object_id' => null,
                                ])->save();

                                foreach ($objects as $object) {
                                    $storage->deleteQuietly($object);
                                }

                                $purgedPhotos++;
                            }
                        });

                    if ($event->status !== EventStatus::Archived) {
                        $event->update(['status' => EventStatus::Archived->value]);
                    }
                }
            });

        $this->info("Expired sessions updated: {$expiredSessions}. Purged exports: {$purgedExports}. Retention-purged photos: {$purgedPhotos}.");

        return self::SUCCESS;
    }
}
