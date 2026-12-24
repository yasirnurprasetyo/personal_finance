<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SavingsGoal\CancelSavingsContributionRequest;
use App\Http\Requests\SavingsGoal\ListSavingsGoalsRequest;
use App\Http\Requests\SavingsGoal\StoreSavingsContributionRequest;
use App\Http\Requests\SavingsGoal\StoreSavingsGoalRequest;
use App\Http\Requests\SavingsGoal\UpdateSavingsGoalRequest;
use App\Http\Resources\SavingsGoalContributionResource;
use App\Http\Resources\SavingsGoalResource;
use App\Models\SavingsGoal;
use App\Models\SavingsGoalContribution;
use App\Models\User;
use App\Models\Workspace;
use App\Services\SavingsGoalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SavingsGoalController extends Controller
{
    public function __construct(
        private readonly SavingsGoalService $goalService,
    ) {}

    public function index(ListSavingsGoalsRequest $request, Workspace $workspace): JsonResponse
    {
        $paginator = $this->goalService->list($workspace, $request->validated());

        return response()->json([
            'savings_goals' => SavingsGoalResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreSavingsGoalRequest $request, Workspace $workspace): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $goal = $this->goalService->create($workspace, $request->validated(), $actor);

        return response()->json([
            'message' => 'Target tabungan berhasil dibuat.',
            'savings_goal' => new SavingsGoalResource($goal),
            'progress' => $this->goalService->calculateProgress($goal),
        ], 201);
    }

    public function show(Workspace $workspace, SavingsGoal $goal): JsonResponse
    {
        Gate::authorize('readFinancialRecords', $workspace);

        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $goal);

        $goal->load([
            'creator',
            'contributions.transferTransaction',
            'contributions.creator',
            'contributions.canceller',
        ])->loadCount('contributions');

        return response()->json([
            'savings_goal' => new SavingsGoalResource($goal),
            'progress' => $this->goalService->calculateProgress($goal),
        ]);
    }

    public function update(UpdateSavingsGoalRequest $request, Workspace $workspace, SavingsGoal $goal): JsonResponse
    {
        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->goalService->update($workspace, $goal, $request->validated(), $actor);

        return response()->json([
            'message' => 'Target tabungan berhasil diperbarui.',
            'savings_goal' => new SavingsGoalResource($updated),
            'progress' => $this->goalService->calculateProgress($updated),
        ]);
    }

    public function destroy(Workspace $workspace, SavingsGoal $goal): JsonResponse
    {
        Gate::authorize('manageFinancialRecords', $workspace);

        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('delete', $goal);

        $this->goalService->delete($workspace, $goal);

        return response()->json([
            'message' => 'Target tabungan berhasil dihapus.',
        ]);
    }

    public function pause(Workspace $workspace, SavingsGoal $goal): JsonResponse
    {
        Gate::authorize('manageFinancialRecords', $workspace);

        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('update', $goal);

        /** @var User $actor */
        $actor = request()->user();

        $paused = $this->goalService->pause($workspace, $goal, $actor);

        return response()->json([
            'message' => 'Target tabungan berhasil dijeda.',
            'savings_goal' => new SavingsGoalResource($paused),
        ]);
    }

    public function resume(Workspace $workspace, SavingsGoal $goal): JsonResponse
    {
        Gate::authorize('manageFinancialRecords', $workspace);

        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('update', $goal);

        /** @var User $actor */
        $actor = request()->user();

        $resumed = $this->goalService->resume($workspace, $goal, $actor);

        return response()->json([
            'message' => 'Target tabungan berhasil dilanjutkan.',
            'savings_goal' => new SavingsGoalResource($resumed),
        ]);
    }

    public function indexContributions(Request $request, Workspace $workspace, SavingsGoal $goal): JsonResponse
    {
        Gate::authorize('readFinancialRecords', $workspace);

        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $goal);

        $paginator = $this->goalService->listContributions($workspace, $goal, $request->only(['status', 'per_page']));

        return response()->json([
            'contributions' => SavingsGoalContributionResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function storeContribution(
        StoreSavingsContributionRequest $request,
        Workspace $workspace,
        SavingsGoal $goal,
    ): JsonResponse {
        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $contribution = $this->goalService->recordContribution($workspace, $goal, $request->validated(), $actor);
        $goal->refresh();

        return response()->json([
            'message' => 'Kontribusi target tabungan berhasil dicatat.',
            'contribution' => new SavingsGoalContributionResource($contribution),
            'progress' => $this->goalService->calculateProgress($goal),
        ], 201);
    }

    public function cancelContribution(
        CancelSavingsContributionRequest $request,
        Workspace $workspace,
        SavingsGoal $goal,
        SavingsGoalContribution $contribution,
    ): JsonResponse {
        if ($goal->workspace_id !== $workspace->id || $contribution->savings_goal_id !== $goal->id) {
            abort(404, 'Kontribusi target tabungan tidak ditemukan.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $cancelled = $this->goalService->cancelContribution(
            workspace: $workspace,
            goal: $goal,
            contribution: $contribution,
            actor: $actor,
            reason: $request->validated('reason'),
        );
        $goal->refresh();

        return response()->json([
            'message' => 'Kontribusi target tabungan berhasil dibatalkan tanpa menghapus histori.',
            'contribution' => new SavingsGoalContributionResource($cancelled),
            'progress' => $this->goalService->calculateProgress($goal),
        ]);
    }

    public function progress(Workspace $workspace, SavingsGoal $goal): JsonResponse
    {
        Gate::authorize('readFinancialRecords', $workspace);

        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $goal);

        return response()->json([
            'progress' => $this->goalService->calculateProgress($goal),
        ]);
    }
}
