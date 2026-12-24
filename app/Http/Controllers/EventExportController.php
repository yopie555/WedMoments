<?php

namespace App\Http\Controllers;

use App\Jobs\ExportEventAlbum;
use App\Models\AlbumExport;
use App\Models\DownloadLog;
use App\Models\Event;
use App\Services\AuditLogService;
use App\Services\StorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class EventExportController extends Controller
{
    public function __construct(
        private readonly StorageService $storage,
        private readonly AuditLogService $auditLogs,
    ) {}

    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);
        $event->loadMissing('tenant.activeSubscription');

        $zipAllowed = (bool) ($event->tenant?->activeSubscription?->features['zip_export'] ?? false);
        if (! $zipAllowed) {
            return back()->with('error', 'ZIP album export requires a Premium, Business, or Enterprise plan.');
        }

        $export = AlbumExport::query()->create([
            'event_id' => $event->getKey(),
            'requested_by_user_id' => $request->user()?->getKey(),
            'status' => 'queued',
            'photo_count' => 0,
        ]);

        ExportEventAlbum::dispatch($export->getKey());

        $this->auditLogs->record(
            action: 'event.album_export_requested',
            actor: $request->user(),
            tenant: $event->tenant,
            subject: $export,
            metadata: ['event_id' => $event->getKey()],
            ipAddress: $request->ip(),
        );

        return back()->with('status', 'ZIP album export queued. Refresh shortly to download.');
    }

    public function download(Request $request, Event $event, AlbumExport $albumExport): Response
    {
        Gate::authorize('view', $event);
        abort_if($albumExport->event_id !== $event->getKey() || $albumExport->status !== 'ready', 404);

        $albumExport->load('storageObject');
        abort_if($albumExport->storageObject === null, 404);

        DownloadLog::query()->create([
            'event_id' => $event->getKey(),
            'user_id' => $request->user()?->getKey(),
            'download_type' => 'zip_export',
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return response($this->storage->getBytes($albumExport->storageObject), 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => "attachment; filename=\"wedmoments-{$event->slug}-album.zip\"",
        ]);
    }
}
