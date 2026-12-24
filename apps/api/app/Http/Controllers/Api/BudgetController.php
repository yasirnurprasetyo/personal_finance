<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Budget\ListBudgetsRequest;
use App\Http\Requests\Budget\StoreBudgetItemRequest;
use App\Http\Requests\Budget\StoreBudgetRequest;
use App\Http\Requests\Budget\UpdateBudgetItemRequest;
use App\Http\Requests\Budget\UpdateBudgetRequest;
use App\Http\Resources\BudgetItemResource;
use App\Http\Resources\BudgetResource;
use App\Models\Budget;
use App\Models\BudgetItem;
use App\Models\User;
use App\Models\Workspace;
use App\Services\BudgetRealizationService;
use App\Services\BudgetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class BudgetController extends Controller
{
    public function __construct(
        private readonly BudgetService $budgetService,
        private readonly BudgetRealizationService $realizationService,
    ) {}

    public function index(ListBudgetsRequest $request, Workspace $workspace): JsonResponse
    {
        $paginator = $this->budgetService->list($workspace, $request->validated());

        return response()->json([
            'budgets' => BudgetResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreBudgetRequest $request, Workspace $workspace): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $budget = $this->budgetService->create($workspace, $request->validated(), $actor);

        return response()->json([
            'message' => 'Draft anggaran berhasil dibuat.',
            'budget' => new BudgetResource($budget),
        ], 201);
    }

    public function show(Workspace $workspace, Budget $budget): JsonResponse
    {
        Gate::authorize('readFinancialRecords', $workspace);

        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $budget);

        $budget->load(BudgetService::DETAIL_RELATIONS)->loadCount('items');

        return response()->json([
            'budget' => new BudgetResource($budget),
        ]);
    }

    public function update(UpdateBudgetRequest $request, Workspace $workspace, Budget $budget): JsonResponse
    {
        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->budgetService->update($workspace, $budget, $request->validated(), $actor);

        return response()->json([
            'message' => 'Anggaran berhasil diperbarui.',
            'budget' => new BudgetResource($updated),
        ]);
    }

    public function destroy(Workspace $workspace, Budget $budget): JsonResponse
    {
        Gate::authorize('manageFinancialRecords', $workspace);

        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('delete', $budget);

        $this->budgetService->deleteDraft($workspace, $budget);

        return response()->json([
            'message' => 'Draft anggaran berhasil dihapus.',
        ]);
    }

    public function activate(Workspace $workspace, Budget $budget): JsonResponse
    {
        Gate::authorize('manageFinancialRecords', $workspace);

        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('update', $budget);

        /** @var User $actor */
        $actor = request()->user();

        $activated = $this->budgetService->activate($workspace, $budget, $actor);

        return response()->json([
            'message' => 'Anggaran berhasil diaktifkan.',
            'budget' => new BudgetResource($activated),
        ]);
    }

    public function close(Workspace $workspace, Budget $budget): JsonResponse
    {
        Gate::authorize('manageFinancialRecords', $workspace);

        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('update', $budget);

        /** @var User $actor */
        $actor = request()->user();

        $closed = $this->budgetService->close($workspace, $budget, $actor);

        return response()->json([
            'message' => 'Anggaran berhasil ditutup.',
            'budget' => new BudgetResource($closed),
        ]);
    }

    public function indexItems(Workspace $workspace, Budget $budget): JsonResponse
    {
        Gate::authorize('readFinancialRecords', $workspace);

        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $budget);

        $items = $budget->items()->with('category')->get();

        return response()->json([
            'items' => BudgetItemResource::collection($items),
        ]);
    }

    public function storeItem(StoreBudgetItemRequest $request, Workspace $workspace, Budget $budget): JsonResponse
    {
        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $item = $this->budgetService->addItem($workspace, $budget, $request->validated(), $actor);

        return response()->json([
            'message' => 'Item alokasi anggaran berhasil ditambahkan.',
            'item' => new BudgetItemResource($item),
        ], 201);
    }

    public function updateItem(
        UpdateBudgetItemRequest $request,
        Workspace $workspace,
        Budget $budget,
        BudgetItem $item,
    ): JsonResponse {
        if ($budget->workspace_id !== $workspace->id || $item->budget_id !== $budget->id) {
            abort(404, 'Item anggaran tidak ditemukan pada anggaran ini.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->budgetService->updateItem($workspace, $budget, $item, $request->validated(), $actor);

        return response()->json([
            'message' => 'Item alokasi anggaran berhasil diperbarui.',
            'item' => new BudgetItemResource($updated),
        ]);
    }

    public function destroyItem(Workspace $workspace, Budget $budget, BudgetItem $item): JsonResponse
    {
        Gate::authorize('manageFinancialRecords', $workspace);

        if ($budget->workspace_id !== $workspace->id || $item->budget_id !== $budget->id) {
            abort(404, 'Item anggaran tidak ditemukan pada anggaran ini.');
        }

        Gate::authorize('update', $budget);

        /** @var User $actor */
        $actor = request()->user();

        $this->budgetService->deleteItem($workspace, $budget, $item, $actor);

        return response()->json([
            'message' => 'Item alokasi anggaran berhasil dihapus.',
        ]);
    }

    public function realization(Workspace $workspace, Budget $budget): JsonResponse
    {
        Gate::authorize('readFinancialRecords', $workspace);

        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $budget);

        return response()->json([
            'realization' => $this->realizationService->calculate($budget),
        ]);
    }
}
