<?php

namespace App\Services;

use App\Enums\GuestSessionStatus;
use App\Enums\PhotoStatus;
use App\Events\PhotoPublishedToGallery;
use App\Models\GuestSession;
use App\Models\Photo;
use App\Models\PhotoModeration;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Transitions photo moderation states, syncs guest session quota on delete, and broadcasts live gallery updates.
 */
class PhotoModerationService
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
        private readonly StorageService $storage,
    ) {}

    public function moderate(
        Photo $photo,
        User $moderator,
        PhotoStatus $toStatus,
        ?string $reason = null,
        ?string $ipAddress = null,
    ): Photo {
        $photo->loadMissing(['event.setting', 'storageObject', 'framedObject', 'thumbnailObject']);
        $fromStatus = $photo->status->value;
        $objectsToDelete = [];

        DB::transaction(function () use ($photo, $moderator, $fromStatus, $toStatus, $reason, $ipAddress, &$objectsToDelete): void {
            $lockedPhoto = Photo::query()->whereKey($photo->getKey())->lockForUpdate()->firstOrFail();

            $updates = ['status' => $toStatus->value];
            if ($toStatus === PhotoStatus::Deleted) {
                $objectsToDelete = array_filter([
                    $photo->storageObject,
                    $photo->framedObject,
                    $photo->thumbnailObject,
                ]);
                $updates['storage_object_id'] = null;
                $updates['framed_object_id'] = null;
                $updates['thumbnail_object_id'] = null;
            }

            $lockedPhoto->forceFill($updates)->save();

            if ($lockedPhoto->guest_session_id !== null) {
                $lockedSession = GuestSession::query()
                    ->whereKey($lockedPhoto->guest_session_id)
                    ->lockForUpdate()
                    ->first();

                if ($lockedSession !== null) {
                    $activePhotoCount = Photo::query()
                        ->where('guest_session_id', $lockedSession->getKey())
                        ->where('status', '!=', PhotoStatus::Deleted->value)
                        ->count();

                    $sessionUpdates = ['photo_count' => $activePhotoCount];
                    if ($lockedSession->status === GuestSessionStatus::Exhausted && $activePhotoCount < $lockedSession->photo_limit) {
                        $sessionUpdates['status'] = GuestSessionStatus::Active->value;
                    } elseif ($lockedSession->status === GuestSessionStatus::Active && $activePhotoCount >= $lockedSession->photo_limit) {
                        $sessionUpdates['status'] = GuestSessionStatus::Exhausted->value;
                    }

                    $lockedSession->forceFill($sessionUpdates)->save();
                }
            }

            PhotoModeration::query()->create([
                'photo_id' => $lockedPhoto->getKey(),
                'moderator_user_id' => $moderator->getKey(),
                'from_status' => $fromStatus,
                'to_status' => $toStatus->value,
                'reason' => $reason,
                'created_at' => now(),
            ]);

            $this->auditLogs->record(
                action: 'photo.moderated',
                actor: $moderator,
                tenant: $photo->tenant,
                subject: $lockedPhoto,
                metadata: [
                    'event_id' => $lockedPhoto->event_id,
                    'from' => $fromStatus,
                    'to' => $toStatus->value,
                ],
                ipAddress: $ipAddress,
            );
        });

        foreach ($objectsToDelete as $object) {
            $this->storage->deleteQuietly($object);
        }

        if (
            $toStatus === PhotoStatus::Approved
            && $fromStatus !== PhotoStatus::Approved->value
            && ($photo->event?->setting?->live_gallery_enabled ?? true)
        ) {
            event(new PhotoPublishedToGallery($photo->event, $photo->fresh()));
        }

        return $photo->fresh();
    }
}
