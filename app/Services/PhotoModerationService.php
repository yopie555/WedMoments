<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Events\PhotoPublishedToGallery;
use App\Models\Photo;
use App\Models\PhotoModeration;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Transitions photo moderation states and broadcasts newly approved photos to Live Gallery.
 */
class PhotoModerationService
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
    ) {}

    public function moderate(
        Photo $photo,
        User $moderator,
        PhotoStatus $toStatus,
        ?string $reason = null,
        ?string $ipAddress = null,
    ): Photo {
        $photo->loadMissing('event.setting');
        $fromStatus = $photo->status->value;

        DB::transaction(function () use ($photo, $moderator, $fromStatus, $toStatus, $reason, $ipAddress): void {
            $photo->forceFill(['status' => $toStatus->value])->save();

            PhotoModeration::query()->create([
                'photo_id' => $photo->getKey(),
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
                subject: $photo,
                metadata: [
                    'event_id' => $photo->event_id,
                    'from' => $fromStatus,
                    'to' => $toStatus->value,
                ],
                ipAddress: $ipAddress,
            );
        });

        if (
            $toStatus === PhotoStatus::Approved
            && $fromStatus !== PhotoStatus::Approved->value
            && ($photo->event?->setting?->live_gallery_enabled ?? true)
        ) {
            event(new PhotoPublishedToGallery($photo->event, $photo));
        }

        return $photo->fresh();
    }
}
