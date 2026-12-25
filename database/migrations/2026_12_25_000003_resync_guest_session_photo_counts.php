<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('guest_sessions')->orderBy('id')->chunkById(100, function ($sessions): void {
            foreach ($sessions as $session) {
                $actualCount = DB::table('photos')
                    ->where('guest_session_id', $session->id)
                    ->where('status', '!=', 'deleted')
                    ->whereNull('deleted_at')
                    ->count();

                $updates = [];
                if ((int) $session->photo_count !== $actualCount) {
                    $updates['photo_count'] = $actualCount;
                }

                if ($session->status === 'exhausted' && $actualCount < (int) $session->photo_limit) {
                    $updates['status'] = 'active';
                }

                if ($updates !== []) {
                    DB::table('guest_sessions')
                        ->where('id', $session->id)
                        ->update($updates);
                }
            }
        });
    }

    public function down(): void
    {
        // Data resync migration; nothing to revert.
    }
};
