<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ListAccountsRequest;
use App\Http\Requests\Account\StoreAccountRequest;
use App\Http\Requests\Account\UpdateAccountRequest;
use App\Http\Resources\AccountResource;
use App\Models\Account;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AccountService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AccountController extends Controller
{
    public function __construct(
        private readonly AccountService $accountService,
    ) {}

    public function index(ListAccountsRequest $request, Workspace $workspace): JsonResponse
    {
        $result = $this->accountService->list($workspace, $request->validated());

        if ($result instanceof LengthAwarePaginator) {
            return response()->json([
                'accounts' => AccountResource::collection($result->items()),
                'meta' => [
                    'current_page' => $result->currentPage(),
                    'last_page' => $result->lastPage(),
                    'per_page' => $result->perPage(),
                    'total' => $result->total(),
                ],
            ]);
        }

        return response()->json([
            'accounts' => AccountResource::collection($result),
            'meta' => [
                'tree' => true,
                'total' => $result->count(),
            ],
        ]);
    }

    public function store(StoreAccountRequest $request, Workspace $workspace): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $account = $this->accountService->create(
            workspace: $workspace,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Akun berhasil dibuat.',
            'account' => new AccountResource($account),
        ], 201);
    }

    public function show(Workspace $workspace, Account $account): JsonResponse
    {
        Gate::authorize('readMasterData', $workspace);

        if ($account->workspace_id !== $workspace->id) {
            abort(404, 'Akun tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $account);

        $account->load(['parent', 'children'])->loadCount('children');

        return response()->json([
            'account' => new AccountResource($account),
        ]);
    }

    public function update(
        UpdateAccountRequest $request,
        Workspace $workspace,
        Account $account,
    ): JsonResponse {
        if ($account->workspace_id !== $workspace->id) {
            abort(404, 'Akun tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('update', $account);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->accountService->update(
            workspace: $workspace,
            account: $account,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Akun berhasil diperbarui.',
            'account' => new AccountResource($updated),
        ]);
    }

    public function destroy(Workspace $workspace, Account $account): JsonResponse
    {
        Gate::authorize('manageMasterData', $workspace);

        if ($account->workspace_id !== $workspace->id) {
            abort(404, 'Akun tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('delete', $account);

        /** @var User $actor */
        $actor = request()->user();

        $this->accountService->delete(
            workspace: $workspace,
            account: $account,
            actor: $actor,
        );

        return response()->json([
            'message' => 'Akun berhasil dihapus.',
        ]);
    }
}
