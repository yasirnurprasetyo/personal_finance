<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\WorkspaceController;
use App\Http\Controllers\Api\WorkspaceMemberController;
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

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    Route::get('/workspaces', [WorkspaceController::class, 'index']);
    Route::post('/workspaces', [WorkspaceController::class, 'store']);
    Route::get('/workspaces/current', [WorkspaceController::class, 'current']);
    Route::get('/workspaces/{workspace}', [WorkspaceController::class, 'show'])->whereUuid('workspace');
    Route::patch('/workspaces/{workspace}', [WorkspaceController::class, 'update'])->whereUuid('workspace');
    Route::delete('/workspaces/{workspace}', [WorkspaceController::class, 'destroy'])->whereUuid('workspace');

    Route::get('/workspaces/{workspace}/members', [WorkspaceMemberController::class, 'index'])
        ->whereUuid('workspace');
    Route::patch('/workspaces/{workspace}/members/{member}', [WorkspaceMemberController::class, 'update'])
        ->whereUuid(['workspace', 'member']);
    Route::delete('/workspaces/{workspace}/members/{member}', [WorkspaceMemberController::class, 'destroy'])
        ->whereUuid(['workspace', 'member']);
    Route::post('/workspaces/{workspace}/transfer-ownership', [WorkspaceMemberController::class, 'transferOwnership'])
        ->whereUuid('workspace');

    Route::get('/workspaces/{workspace}/accounts', [AccountController::class, 'index'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/accounts', [AccountController::class, 'store'])
        ->whereUuid('workspace');
    Route::get('/workspaces/{workspace}/accounts/{account}', [AccountController::class, 'show'])
        ->whereUuid(['workspace', 'account']);
    Route::put('/workspaces/{workspace}/accounts/{account}', [AccountController::class, 'update'])
        ->whereUuid(['workspace', 'account']);
    Route::delete('/workspaces/{workspace}/accounts/{account}', [AccountController::class, 'destroy'])
        ->whereUuid(['workspace', 'account']);

    Route::get('/workspaces/{workspace}/categories', [CategoryController::class, 'index'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/categories', [CategoryController::class, 'store'])
        ->whereUuid('workspace');
    Route::get('/workspaces/{workspace}/categories/{category}', [CategoryController::class, 'show'])
        ->whereUuid(['workspace', 'category']);
    Route::put('/workspaces/{workspace}/categories/{category}', [CategoryController::class, 'update'])
        ->whereUuid(['workspace', 'category']);
    Route::delete('/workspaces/{workspace}/categories/{category}', [CategoryController::class, 'destroy'])
        ->whereUuid(['workspace', 'category']);
});

Route::prefix('v1')->group(function (): void {
    // Endpoint bisnis versi 1 akan ditambahkan pada phase berikutnya.
});
