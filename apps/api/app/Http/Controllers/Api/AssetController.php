<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Asset\DisposeAssetRequest;
use App\Http\Requests\Asset\ListAssetsRequest;
use App\Http\Requests\Asset\RecordAssetEventRequest;
use App\Http\Requests\Asset\StoreAssetRequest;
use App\Http\Requests\Asset\UpdateAssetRequest;
use App\Http\Resources\AssetEventResource;
use App\Http\Resources\AssetResource;
use App\Models\Asset;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AssetEventService;
use App\Services\AssetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AssetController extends Controller
{
    public function __construct(
        private readonly AssetService $assetService,
        private readonly AssetEventService $eventService,
    ) {}

    public function index(ListAssetsRequest $request, Workspace $workspace): JsonResponse
    {
        $paginator = $this->assetService->list($workspace, $request->validated());

        return response()->json([
            'assets' => AssetResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreAssetRequest $request, Workspace $workspace): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $result = $this->assetService->create(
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

    public function show(Workspace $workspace, Asset $asset): JsonResponse
    {
        Gate::authorize('readFinancialRecords', $workspace);

        if ($asset->workspace_id !== $workspace->id) {
            abort(404, 'Aset tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $asset);

        $asset->load(array_merge(AssetService::DETAIL_RELATIONS, [
            'events.counterpartCoa',
            'events.cashBankAccount',
            'events.liability',
            'events.journalEntry',
            'events.creator',
        ]))->loadCount('events');

        return response()->json([
            'asset' => new AssetResource($asset),
        ]);
    }

    public function update(UpdateAssetRequest $request, Workspace $workspace, Asset $asset): JsonResponse
    {
        if ($asset->workspace_id !== $workspace->id) {
            abort(404, 'Aset tidak ditemukan pada workspace ini.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->assetService->update(
            workspace: $workspace,
            asset: $asset,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Data aset berhasil diperbarui.',
            'asset' => new AssetResource($updated),
        ]);
    }

    public function indexEvents(Request $request, Workspace $workspace, Asset $asset): JsonResponse
    {
        Gate::authorize('readFinancialRecords', $workspace);

        if ($asset->workspace_id !== $workspace->id) {
            abort(404, 'Aset tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $asset);

        $paginator = $this->eventService->listEvents($workspace, $asset, $request->only(['event_type', 'per_page']));

        return response()->json([
            'events' => AssetEventResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function storeEvent(
        RecordAssetEventRequest $request,
        Workspace $workspace,
        Asset $asset,
    ): JsonResponse {
        if ($asset->workspace_id !== $workspace->id) {
            abort(404, 'Aset tidak ditemukan pada workspace ini.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $result = $this->eventService->recordEvent(
            workspace: $workspace,
            asset: $asset,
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

    public function dispose(
        DisposeAssetRequest $request,
        Workspace $workspace,
        Asset $asset,
    ): JsonResponse {
        if ($asset->workspace_id !== $workspace->id) {
            abort(404, 'Aset tidak ditemukan pada workspace ini.');
        }

        /** @var User $actor */
        $actor = $request->user();

        $result = $this->eventService->dispose(
            workspace: $workspace,
            asset: $asset,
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
