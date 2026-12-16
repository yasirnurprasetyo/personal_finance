<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RelatedParty\ListRelatedPartiesRequest;
use App\Http\Requests\RelatedParty\StoreRelatedPartyRequest;
use App\Http\Requests\RelatedParty\UpdateRelatedPartyRequest;
use App\Http\Resources\RelatedPartyResource;
use App\Models\RelatedParty;
use App\Models\User;
use App\Models\Workspace;
use App\Services\RelatedPartyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class RelatedPartyController extends Controller
{
    public function __construct(
        private readonly RelatedPartyService $relatedPartyService,
    ) {}

    public function index(ListRelatedPartiesRequest $request, Workspace $workspace): JsonResponse
    {
        $paginator = $this->relatedPartyService->list($workspace, $request->validated());

        return response()->json([
            'parties' => RelatedPartyResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreRelatedPartyRequest $request, Workspace $workspace): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $party = $this->relatedPartyService->create(
            workspace: $workspace,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Pihak terkait berhasil dibuat.',
            'party' => new RelatedPartyResource($party),
        ], 201);
    }

    public function show(Workspace $workspace, RelatedParty $party): JsonResponse
    {
        Gate::authorize('readMasterData', $workspace);

        if ($party->workspace_id !== $workspace->id) {
            abort(404, 'Pihak terkait tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('view', $party);

        return response()->json([
            'party' => new RelatedPartyResource($party),
        ]);
    }

    public function update(
        UpdateRelatedPartyRequest $request,
        Workspace $workspace,
        RelatedParty $party,
    ): JsonResponse {
        if ($party->workspace_id !== $workspace->id) {
            abort(404, 'Pihak terkait tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('update', $party);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->relatedPartyService->update(
            workspace: $workspace,
            party: $party,
            data: $request->validated(),
            actor: $actor,
        );

        return response()->json([
            'message' => 'Pihak terkait berhasil diperbarui.',
            'party' => new RelatedPartyResource($updated),
        ]);
    }

    public function destroy(Workspace $workspace, RelatedParty $party): JsonResponse
    {
        Gate::authorize('manageMasterData', $workspace);

        if ($party->workspace_id !== $workspace->id) {
            abort(404, 'Pihak terkait tidak ditemukan pada workspace ini.');
        }

        Gate::authorize('delete', $party);

        /** @var User $actor */
        $actor = request()->user();

        $this->relatedPartyService->delete(
            workspace: $workspace,
            party: $party,
            actor: $actor,
        );

        return response()->json([
            'message' => 'Pihak terkait berhasil dihapus.',
        ]);
    }
}
