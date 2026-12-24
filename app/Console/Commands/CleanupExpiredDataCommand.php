<?php

namespace App\Console\Commands;

use App\Enums\GuestSessionStatus;
use App\Models\AlbumExport;
use App\Models\GuestSession;
use App\Services\StorageService;
use Illuminate\Console\Command;

class CleanupExpiredDataCommand extends Command
{
    protected $signature = 'wedmoments:cleanup-expired';

    protected $description = 'Mark expired guest sessions and purge expired ZIP album exports.';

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

        $this->info("Expired sessions updated: {$expiredSessions}. Purged exports: {$purgedExports}.");

        return self::SUCCESS;
    }
}
