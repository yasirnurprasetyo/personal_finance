<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Liability\ListLiabilitiesRequest;
use App\Http\Requests\Liability\RecordLiabilityEventRequest;
use App\Http\Requests\Liability\RepayLiabilityRequest;
use App\Http\Requests\Liability\StoreLiabilityRequest;
use App\Http\Requests\Liability\UpdateLiabilityRequest;
use App\Http\Resources\LiabilityEventResource;
use App\Http\Resources\LiabilityResource;
use App\Models\Liability;
use App\Models\User;
use App\Models\Workspace;
use App\Services\LiabilityEventService;
use App\Services\LiabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LiabilityController extends Controller
{
    public function __construct(
        private readonly LiabilityService $liabilityService,
        private readonly LiabilityEventService $eventService,
    ) {}

    public function index(ListLiabilitiesRequest $request, Workspace $workspace): JsonResponse
    {
        $paginator = $this->liabilityService->list($workspace, $request->validated());

        return response()->json([
            'liabilities' => LiabilityResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreLiabilityRequest $request, Workspace $workspace): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $result = $this->liabilityService->create(
            workspace: $workspace,
            data: $request->validated(),
            actor: $actor,
            idempotencyKey: $request->idempotencyKey(),
        );

        $response = response()->json($result['payload'], $result['status']);

        if ($result['replayed']) {
            $response->header('X-Idempotent-Replayed', 'true');
        }

        return $response;
    }

    public function show(Workspace $workspace, Liability $liability): JsonResponse
    {
        Gate::authorize('readFinancialRecords', $workspace);

        if ($liability->workspace_id !== $workspace->id) {
            abort(404, 'Kewajiban tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $liability);

        $liability->load(array_merge(LiabilityService::DETAIL_RELATIONS, [
            'events.counterpartCoa',
            'events.cashBankAccount',
            'events.interestExpenseCoa',
            'events.journalEntry',
            'events.creator',
        ]))->loadCount('events');

        return response()->json([
            'liability' => new LiabilityResource($liability),
        ]);
    }

    public function update(UpdateLiabilityRequest $request, Workspace $workspace, Liability $liability): JsonResponse
    {
        if ($liability->workspace_id !== $workspace->id) {
            abort(404, 'Kewajiban tidak ditemukan pada workspace ini.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->liabilityService->update(
            workspace: $workspace,
            liability: $liability,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Data kewajiban berhasil diperbarui.',
            'liability' => new LiabilityResource($updated),
        ]);
    }

    public function indexEvents(Request $request, Workspace $workspace, Liability $liability): JsonResponse
    {
        Gate::authorize('readFinancialRecords', $workspace);

        if ($liability->workspace_id !== $workspace->id) {
            abort(404, 'Kewajiban tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $liability);

        $paginator = $this->eventService->listEvents($workspace, $liability, $request->only(['event_type', 'per_page']));

        return response()->json([
            'events' => LiabilityEventResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function storeEvent(
        RecordLiabilityEventRequest $request,
        Workspace $workspace,
        Liability $liability,
    ): JsonResponse {
        if ($liability->workspace_id !== $workspace->id) {
            abort(404, 'Kewajiban tidak ditemukan pada workspace ini.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $result = $this->eventService->recordEvent(
            workspace: $workspace,
            liability: $liability,
            data: $request->validated(),
            actor: $actor,
            idempotencyKey: $request->idempotencyKey(),
        );

        $response = response()->json($result['payload'], $result['status']);

        if ($result['replayed']) {
            $response->header('X-Idempotent-Replayed', 'true');
        }

        return $response;
    }

    public function repay(
        RepayLiabilityRequest $request,
        Workspace $workspace,
        Liability $liability,
    ): JsonResponse {
        if ($liability->workspace_id !== $workspace->id) {
            abort(404, 'Kewajiban tidak ditemukan pada workspace ini.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $result = $this->eventService->repay(
            workspace: $workspace,
            liability: $liability,
            data: $request->validated(),
            actor: $actor,
            idempotencyKey: $request->idempotencyKey(),
        );

        $response = response()->json($result['payload'], $result['status']);

        if ($result['replayed']) {
            $response->header('X-Idempotent-Replayed', 'true');
        }

        return $response;
    }
}
