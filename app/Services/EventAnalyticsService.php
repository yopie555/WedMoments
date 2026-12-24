<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Enums\UploadStatus;
use App\Models\DownloadLog;
use App\Models\Event;
use App\Models\Photo;
use Illuminate\Support\Facades\DB;

/**
 * Computes event session, photo, upload, storage, and hourly timeline analytics.
 */
class EventAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(Event $event): array
    {
        $sessionsTotal = $event->guestSessions()->count();
        $exhaustedSessions = $event->guestSessions()->where('status', 'exhausted')->count();
        $acceptedPhotos = $event->photos()->where('status', PhotoStatus::Approved->value)->count();
        $pendingPhotos = $event->photos()->where('status', PhotoStatus::Pending->value)->count();
        $rejectedUploads = $event->photoUploads()->where('status', UploadStatus::Rejected->value)->count();
        $storageBytes = (int) $event->storageObjects()->sum('size_bytes');
        $downloadsCount = DownloadLog::query()->where('event_id', $event->getKey())->count();

        $hourlyActivity = Photo::query()
            ->where('event_id', $event->getKey())
            ->where('status', '!=', PhotoStatus::Deleted->value)
            ->select('event_hour_bucket', DB::raw('COUNT(*) as total'))
            ->groupBy('event_hour_bucket')
            ->orderBy('event_hour_bucket')
            ->get()
            ->map(fn ($row) => [
                'hour_bucket' => $row->event_hour_bucket,
                'count' => (int) $row->total,
            ])
            ->all();

        return [
            'sessions_total' => $sessionsTotal,
            'sessions_exhausted' => $exhaustedSessions,
            'accepted_photos' => $acceptedPhotos,
            'pending_photos' => $pendingPhotos,
            'rejected_uploads' => $rejectedUploads,
            'storage_bytes' => $storageBytes,
            'storage_mb' => round($storageBytes / (1024 * 1024), 2),
            'downloads_count' => $downloadsCount,
            'hourly_activity' => $hourlyActivity,
        ];
    }
}
