<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BudgetController;
use App\Http\Controllers\Api\CashBankAccountController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\FinancialTransactionController;
use App\Http\Controllers\Api\JournalEntryController;
use App\Http\Controllers\Api\LiabilityController;
use App\Http\Controllers\Api\PaymentMethodController;
use App\Http\Controllers\Api\RelatedPartyController;
use App\Http\Controllers\Api\SavingsGoalController;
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

    Route::get('/workspaces/{workspace}/cash-bank', [CashBankAccountController::class, 'index'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/cash-bank', [CashBankAccountController::class, 'store'])
        ->whereUuid('workspace');
    Route::get('/workspaces/{workspace}/cash-bank/{account}', [CashBankAccountController::class, 'show'])
        ->whereUuid(['workspace', 'account']);
    Route::put('/workspaces/{workspace}/cash-bank/{account}', [CashBankAccountController::class, 'update'])
        ->whereUuid(['workspace', 'account']);
    Route::delete('/workspaces/{workspace}/cash-bank/{account}', [CashBankAccountController::class, 'destroy'])
        ->whereUuid(['workspace', 'account']);

    Route::get('/workspaces/{workspace}/parties', [RelatedPartyController::class, 'index'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/parties', [RelatedPartyController::class, 'store'])
        ->whereUuid('workspace');
    Route::get('/workspaces/{workspace}/parties/{party}', [RelatedPartyController::class, 'show'])
        ->whereUuid(['workspace', 'party']);
    Route::put('/workspaces/{workspace}/parties/{party}', [RelatedPartyController::class, 'update'])
        ->whereUuid(['workspace', 'party']);
    Route::delete('/workspaces/{workspace}/parties/{party}', [RelatedPartyController::class, 'destroy'])
        ->whereUuid(['workspace', 'party']);

    Route::get('/workspaces/{workspace}/payment-methods', [PaymentMethodController::class, 'index'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/payment-methods', [PaymentMethodController::class, 'store'])
        ->whereUuid('workspace');
    Route::get('/workspaces/{workspace}/payment-methods/{method}', [PaymentMethodController::class, 'show'])
        ->whereUuid(['workspace', 'method']);
    Route::put('/workspaces/{workspace}/payment-methods/{method}', [PaymentMethodController::class, 'update'])
        ->whereUuid(['workspace', 'method']);
    Route::delete('/workspaces/{workspace}/payment-methods/{method}', [PaymentMethodController::class, 'destroy'])
        ->whereUuid(['workspace', 'method']);

    Route::get('/workspaces/{workspace}/journals', [JournalEntryController::class, 'index'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/journals', [JournalEntryController::class, 'store'])
        ->whereUuid('workspace');
    Route::get('/workspaces/{workspace}/journals/{journal}', [JournalEntryController::class, 'show'])
        ->whereUuid(['workspace', 'journal']);
    Route::put('/workspaces/{workspace}/journals/{journal}', [JournalEntryController::class, 'update'])
        ->whereUuid(['workspace', 'journal']);
    Route::delete('/workspaces/{workspace}/journals/{journal}', [JournalEntryController::class, 'destroy'])
        ->whereUuid(['workspace', 'journal']);
    Route::post('/workspaces/{workspace}/journals/{journal}/post', [JournalEntryController::class, 'post'])
        ->whereUuid(['workspace', 'journal']);
    Route::post('/workspaces/{workspace}/journals/{journal}/reverse', [JournalEntryController::class, 'reverse'])
        ->whereUuid(['workspace', 'journal']);

    Route::get('/workspaces/{workspace}/transactions', [FinancialTransactionController::class, 'index'])
        ->whereUuid('workspace');

    Route::get('/workspaces/{workspace}/transactions/income', [FinancialTransactionController::class, 'indexIncome'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/transactions/income', [FinancialTransactionController::class, 'storeIncome'])
        ->whereUuid('workspace');

    Route::get('/workspaces/{workspace}/transactions/expense', [FinancialTransactionController::class, 'indexExpense'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/transactions/expense', [FinancialTransactionController::class, 'storeExpense'])
        ->whereUuid('workspace');

    Route::get('/workspaces/{workspace}/transactions/transfer', [FinancialTransactionController::class, 'indexTransfer'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/transactions/transfer', [FinancialTransactionController::class, 'storeTransfer'])
        ->whereUuid('workspace');

    Route::get('/workspaces/{workspace}/transactions/{transaction}', [FinancialTransactionController::class, 'show'])
        ->whereUuid(['workspace', 'transaction']);
    Route::put('/workspaces/{workspace}/transactions/{transaction}', [FinancialTransactionController::class, 'update'])
        ->whereUuid(['workspace', 'transaction']);
    Route::delete('/workspaces/{workspace}/transactions/{transaction}', [FinancialTransactionController::class, 'destroy'])
        ->whereUuid(['workspace', 'transaction']);
    Route::post('/workspaces/{workspace}/transactions/{transaction}/post', [FinancialTransactionController::class, 'post'])
        ->whereUuid(['workspace', 'transaction']);

    Route::get('/workspaces/{workspace}/assets', [AssetController::class, 'index'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/assets', [AssetController::class, 'store'])
        ->whereUuid('workspace');
    Route::get('/workspaces/{workspace}/assets/{asset}', [AssetController::class, 'show'])
        ->whereUuid(['workspace', 'asset']);
    Route::put('/workspaces/{workspace}/assets/{asset}', [AssetController::class, 'update'])
        ->whereUuid(['workspace', 'asset']);
    Route::get('/workspaces/{workspace}/assets/{asset}/events', [AssetController::class, 'indexEvents'])
        ->whereUuid(['workspace', 'asset']);
    Route::post('/workspaces/{workspace}/assets/{asset}/events', [AssetController::class, 'storeEvent'])
        ->whereUuid(['workspace', 'asset']);
    Route::post('/workspaces/{workspace}/assets/{asset}/dispose', [AssetController::class, 'dispose'])
        ->whereUuid(['workspace', 'asset']);

    Route::get('/workspaces/{workspace}/liabilities', [LiabilityController::class, 'index'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/liabilities', [LiabilityController::class, 'store'])
        ->whereUuid('workspace');
    Route::get('/workspaces/{workspace}/liabilities/{liability}', [LiabilityController::class, 'show'])
        ->whereUuid(['workspace', 'liability']);
    Route::put('/workspaces/{workspace}/liabilities/{liability}', [LiabilityController::class, 'update'])
        ->whereUuid(['workspace', 'liability']);
    Route::get('/workspaces/{workspace}/liabilities/{liability}/events', [LiabilityController::class, 'indexEvents'])
        ->whereUuid(['workspace', 'liability']);
    Route::post('/workspaces/{workspace}/liabilities/{liability}/events', [LiabilityController::class, 'storeEvent'])
        ->whereUuid(['workspace', 'liability']);
    Route::post('/workspaces/{workspace}/liabilities/{liability}/repayments', [LiabilityController::class, 'repay'])
        ->whereUuid(['workspace', 'liability']);

    Route::get('/workspaces/{workspace}/budgets', [BudgetController::class, 'index'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/budgets', [BudgetController::class, 'store'])
        ->whereUuid('workspace');
    Route::get('/workspaces/{workspace}/budgets/{budget}', [BudgetController::class, 'show'])
        ->whereUuid(['workspace', 'budget']);
    Route::put('/workspaces/{workspace}/budgets/{budget}', [BudgetController::class, 'update'])
        ->whereUuid(['workspace', 'budget']);
    Route::delete('/workspaces/{workspace}/budgets/{budget}', [BudgetController::class, 'destroy'])
        ->whereUuid(['workspace', 'budget']);
    Route::post('/workspaces/{workspace}/budgets/{budget}/activate', [BudgetController::class, 'activate'])
        ->whereUuid(['workspace', 'budget']);
    Route::post('/workspaces/{workspace}/budgets/{budget}/close', [BudgetController::class, 'close'])
        ->whereUuid(['workspace', 'budget']);
    Route::get('/workspaces/{workspace}/budgets/{budget}/items', [BudgetController::class, 'indexItems'])
        ->whereUuid(['workspace', 'budget']);
    Route::post('/workspaces/{workspace}/budgets/{budget}/items', [BudgetController::class, 'storeItem'])
        ->whereUuid(['workspace', 'budget']);
    Route::put('/workspaces/{workspace}/budgets/{budget}/items/{item}', [BudgetController::class, 'updateItem'])
        ->whereUuid(['workspace', 'budget', 'item']);
    Route::delete('/workspaces/{workspace}/budgets/{budget}/items/{item}', [BudgetController::class, 'destroyItem'])
        ->whereUuid(['workspace', 'budget', 'item']);
    Route::get('/workspaces/{workspace}/budgets/{budget}/realization', [BudgetController::class, 'realization'])
        ->whereUuid(['workspace', 'budget']);

    Route::get('/workspaces/{workspace}/savings-goals', [SavingsGoalController::class, 'index'])
        ->whereUuid('workspace');
    Route::post('/workspaces/{workspace}/savings-goals', [SavingsGoalController::class, 'store'])
        ->whereUuid('workspace');
    Route::get('/workspaces/{workspace}/savings-goals/{goal}', [SavingsGoalController::class, 'show'])
        ->whereUuid(['workspace', 'goal']);
    Route::put('/workspaces/{workspace}/savings-goals/{goal}', [SavingsGoalController::class, 'update'])
        ->whereUuid(['workspace', 'goal']);
    Route::delete('/workspaces/{workspace}/savings-goals/{goal}', [SavingsGoalController::class, 'destroy'])
        ->whereUuid(['workspace', 'goal']);
    Route::post('/workspaces/{workspace}/savings-goals/{goal}/pause', [SavingsGoalController::class, 'pause'])
        ->whereUuid(['workspace', 'goal']);
    Route::post('/workspaces/{workspace}/savings-goals/{goal}/resume', [SavingsGoalController::class, 'resume'])
        ->whereUuid(['workspace', 'goal']);
    Route::get('/workspaces/{workspace}/savings-goals/{goal}/contributions', [SavingsGoalController::class, 'indexContributions'])
        ->whereUuid(['workspace', 'goal']);
    Route::post('/workspaces/{workspace}/savings-goals/{goal}/contributions', [SavingsGoalController::class, 'storeContribution'])
        ->whereUuid(['workspace', 'goal']);
    Route::post('/workspaces/{workspace}/savings-goals/{goal}/contributions/{contribution}/cancel', [SavingsGoalController::class, 'cancelContribution'])
        ->whereUuid(['workspace', 'goal', 'contribution']);
    Route::get('/workspaces/{workspace}/savings-goals/{goal}/progress', [SavingsGoalController::class, 'progress'])
        ->whereUuid(['workspace', 'goal']);
});

Route::prefix('v1')->group(function (): void {
    // Endpoint bisnis versi 1 akan ditambahkan pada phase berikutnya.
});
