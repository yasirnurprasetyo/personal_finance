<?php

namespace App\Http\Controllers\Api;

use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\ListTransactionsRequest;
use App\Http\Requests\Transaction\ListUnifiedTransactionsRequest;
use App\Http\Requests\Transaction\PostTransactionRequest;
use App\Http\Requests\Transaction\StoreIncomeExpenseTransactionRequest;
use App\Http\Requests\Transaction\StoreTransferTransactionRequest;
use App\Http\Requests\Transaction\UpdateTransactionRequest;
use App\Http\Resources\FinancialTransactionResource;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Models\Workspace;
use App\Services\FinancialTransactionService;
use App\Services\TransactionPostingService;
use App\Services\UnifiedTransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class FinancialTransactionController extends Controller
{
    public function __construct(
        private readonly FinancialTransactionService $transactionService,
        private readonly TransactionPostingService $postingService,
        private readonly UnifiedTransactionService $unifiedTransactionService,
    ) {}

    public function index(ListUnifiedTransactionsRequest $request, Workspace $workspace): JsonResponse
    {
        $paginator = $this->unifiedTransactionService->list($workspace, $request->validated());

        return response()->json([
            'transactions' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function indexIncome(ListTransactionsRequest $request, Workspace $workspace): JsonResponse
    {
        return $this->listByType($request, $workspace, TransactionType::INCOME);
    }

    public function storeIncome(StoreIncomeExpenseTransactionRequest $request, Workspace $workspace): JsonResponse
    {
        return $this->createByType($request->validated(), $workspace, TransactionType::INCOME, $request->user());
    }

    public function indexExpense(ListTransactionsRequest $request, Workspace $workspace): JsonResponse
    {
        return $this->listByType($request, $workspace, TransactionType::EXPENSE);
    }

    public function storeExpense(StoreIncomeExpenseTransactionRequest $request, Workspace $workspace): JsonResponse
    {
        return $this->createByType($request->validated(), $workspace, TransactionType::EXPENSE, $request->user());
    }

    public function indexTransfer(ListTransactionsRequest $request, Workspace $workspace): JsonResponse
    {
        return $this->listByType($request, $workspace, TransactionType::TRANSFER);
    }

    public function storeTransfer(StoreTransferTransactionRequest $request, Workspace $workspace): JsonResponse
    {
        return $this->createByType($request->validated(), $workspace, TransactionType::TRANSFER, $request->user());
    }

    public function show(Workspace $workspace, FinancialTransaction $transaction): JsonResponse
    {
        Gate::authorize('readFinancialRecords', $workspace);

        if ($transaction->workspace_id !== $workspace->id) {
            abort(404, 'Transaksi tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $transaction);

        $transaction->load(FinancialTransactionService::DETAIL_RELATIONS);

        return response()->json([
            'transaction' => new FinancialTransactionResource($transaction),
        ]);
    }

    public function update(
        UpdateTransactionRequest $request,
        Workspace $workspace,
        FinancialTransaction $transaction,
    ): JsonResponse {
        if ($transaction->workspace_id !== $workspace->id) {
            abort(404, 'Transaksi tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('update', $transaction);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->transactionService->updateDraft(
            workspace: $workspace,
            transaction: $transaction,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Draft transaksi berhasil diperbarui.',
            'transaction' => new FinancialTransactionResource($updated),
        ]);
    }

    public function destroy(Workspace $workspace, FinancialTransaction $transaction): JsonResponse
    {
        Gate::authorize('manageFinancialRecords', $workspace);

        if ($transaction->workspace_id !== $workspace->id) {
            abort(404, 'Transaksi tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('delete', $transaction);

        /** @var User $actor */
        $actor = request()->user();

        $this->transactionService->deleteDraft(
            workspace: $workspace,
            transaction: $transaction,
            actor: $actor,
        );

        return response()->json([
            'message' => 'Draft transaksi berhasil dihapus.',
        ]);
    }

    public function post(
        PostTransactionRequest $request,
        Workspace $workspace,
        FinancialTransaction $transaction,
    ): JsonResponse {
        if ($transaction->workspace_id !== $workspace->id) {
            abort(404, 'Transaksi tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('post', $transaction);

        /** @var User $actor */
        $actor = $request->user();

        $bodyPayload = collect($request->all())
            ->except(['idempotency_key'])
            ->all();

        $result = $this->postingService->post(
            workspace: $workspace,
            transaction: $transaction,
            actor: $actor,
            idempotencyKey: $request->idempotencyKey(),
            requestPayload: $bodyPayload,
        );

        $response = response()->json($result['payload'], $result['status']);

        if ($result['replayed']) {
            $response->header('X-Idempotent-Replayed', 'true');
        }

        return $response;
    }

    private function listByType(
        ListTransactionsRequest $request,
        Workspace $workspace,
        TransactionType $type,
    ): JsonResponse {
        $paginator = $this->transactionService->list($workspace, $type, $request->validated());

        return response()->json([
            'transactions' => FinancialTransactionResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createByType(
        array $data,
        Workspace $workspace,
        TransactionType $type,
        ?User $actor,
    ): JsonResponse {
        if ($actor === null) {
            abort(401, 'Unauthenticated.');
        }

        $transaction = $this->transactionService->createDraft(
            workspace: $workspace,
            type: $type,
            data: $data,
            actor: $actor,
        );

        return response()->json([
            'message' => 'Draft transaksi berhasil dibuat.',
            'transaction' => new FinancialTransactionResource($transaction),
        ], 201);
    }
}
