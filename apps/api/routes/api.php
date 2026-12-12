<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function (): JsonResponse {
    $databaseConnected = false;
    $databaseError = null;

    try {
        DB::connection()->getPdo();
        $databaseConnected = true;
    } catch (Throwable $exception) {
        $databaseError = $exception->getMessage();
    }

    return response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'environment' => config('app.env'),
        'timezone' => config('app.timezone'),
        'locale' => config('app.locale'),
        'timestamp' => now()->toIso8601String(),
        'database' => [
            'connection' => config('database.default'),
            'connected' => $databaseConnected,
            'error' => app()->hasDebugModeEnabled() ? $databaseError : null,
        ],
    ]);
});

Route::prefix('v1')->group(function (): void {
    // Endpoint bisnis versi 1 akan ditambahkan mulai Phase 2.
});
