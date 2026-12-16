<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CashBank\ListCashBankAccountsRequest;
use App\Http\Requests\CashBank\StoreCashBankAccountRequest;
use App\Http\Requests\CashBank\UpdateCashBankAccountRequest;
use App\Http\Resources\CashBankAccountResource;
use App\Models\CashBankAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CashBankAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CashBankAccountController extends Controller
{
    public function __construct(
        private readonly CashBankAccountService $cashBankService,
    ) {}

    public function index(ListCashBankAccountsRequest $request, Workspace $workspace): JsonResponse
    {
        $paginator = $this->cashBankService->list($workspace, $request->validated());

        return response()->json([
            'cash_bank_accounts' => CashBankAccountResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreCashBankAccountRequest $request, Workspace $workspace): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $account = $this->cashBankService->create(
            workspace: $workspace,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Akun Kas & Bank berhasil dibuat.',
            'cash_bank_account' => new CashBankAccountResource($account),
        ], 201);
    }

    public function show(Workspace $workspace, CashBankAccount $account): JsonResponse
    {
        Gate::authorize('readMasterData', $workspace);

        if ($account->workspace_id !== $workspace->id) {
            abort(404, 'Akun Kas & Bank tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $account);

        $account->load('linkedCoa');

        return response()->json([
            'cash_bank_account' => new CashBankAccountResource($account),
        ]);
    }

    public function update(
        UpdateCashBankAccountRequest $request,
        Workspace $workspace,
        CashBankAccount $account,
    ): JsonResponse {
        if ($account->workspace_id !== $workspace->id) {
            abort(404, 'Akun Kas & Bank tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('update', $account);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->cashBankService->update(
            workspace: $workspace,
            account: $account,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Akun Kas & Bank berhasil diperbarui.',
            'cash_bank_account' => new CashBankAccountResource($updated),
        ]);
    }

    public function destroy(Workspace $workspace, CashBankAccount $account): JsonResponse
    {
        Gate::authorize('manageMasterData', $workspace);

        if ($account->workspace_id !== $workspace->id) {
            abort(404, 'Akun Kas & Bank tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('delete', $account);

        /** @var User $actor */
        $actor = request()->user();

        $this->cashBankService->delete(
            workspace: $workspace,
            account: $account,
            actor: $actor,
        );

        return response()->json([
            'message' => 'Akun Kas & Bank berhasil dihapus.',
        ]);
    }
}
