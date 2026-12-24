<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class HealthCheckController extends Controller
{
    public function ready(): JsonResponse
    {
        $checks = [
            'database' => 'ok',
            'storage' => 'ok',
        ];
        $healthy = true;

        try {
            DB::select('SELECT 1');
        } catch (Throwable) {
            $checks['database'] = 'error';
            $healthy = false;
        }

        try {
            $disk = (string) config('filesystems.default', 'local');
            Storage::disk($disk)->exists('.health-probe');
        } catch (Throwable) {
            $checks['storage'] = 'error';
            $healthy = false;
        }

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }
}
