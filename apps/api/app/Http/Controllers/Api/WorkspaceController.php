<?php

namespace App\Http\Controllers\Api;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspace\StoreWorkspaceRequest;
use App\Http\Requests\Workspace\UpdateWorkspaceRequest;
use App\Http\Resources\WorkspaceResource;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\CurrentWorkspaceResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class WorkspaceController extends Controller
{
    public function __construct(
        private readonly CurrentWorkspaceResolver $workspaceResolver,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $workspaces = Workspace::query()
            ->forMember($user)
            ->with('owner')
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'workspaces' => WorkspaceResource::collection($workspaces),
        ]);
    }

    public function store(StoreWorkspaceRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $workspace = DB::transaction(function () use ($user, $validated): Workspace {
            $created = Workspace::query()->create([
                'name' => $validated['name'],
                'type' => $validated['type'],
                'description' => $validated['description'] ?? null,
                'owner_id' => $user->id,
            ]);

            WorkspaceMember::query()->create([
                'workspace_id' => $created->id,
                'user_id' => $user->id,
                'role' => WorkspaceRole::OWNER,
                'joined_at' => now(),
            ]);

            return $created->load('owner');
        });

        if ($request->hasSession()) {
            $request->session()->put(CurrentWorkspaceResolver::SESSION_KEY, $workspace->id);
        }

        return response()->json([
            'message' => 'Workspace berhasil dibuat.',
            'workspace' => new WorkspaceResource($workspace),
        ], 201);
    }

    public function current(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $workspace = $this->workspaceResolver->resolve($request, $user);

        return response()->json([
            'workspace' => $workspace !== null ? new WorkspaceResource($workspace) : null,
        ]);
    }

    public function show(Workspace $workspace): JsonResponse
    {
        Gate::authorize('view', $workspace);

        $workspace->load('owner');

        return response()->json([
            'workspace' => new WorkspaceResource($workspace),
        ]);
    }

    public function update(UpdateWorkspaceRequest $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('update', $workspace);

        $validated = $request->validated();

        $updated = DB::transaction(function () use ($workspace, $validated): Workspace {
            $workspace->fill($validated);
            $workspace->save();

            return $workspace->load('owner');
        });

        return response()->json([
            'message' => 'Workspace berhasil diperbarui.',
            'workspace' => new WorkspaceResource($updated),
        ]);
    }

    public function destroy(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('delete', $workspace);

        $deletedId = $workspace->id;

        DB::transaction(function () use ($workspace): void {
            $workspace->delete();
        });

        if (
            $request->hasSession()
            && $request->session()->get(CurrentWorkspaceResolver::SESSION_KEY) === $deletedId
        ) {
            $request->session()->forget(CurrentWorkspaceResolver::SESSION_KEY);
        }

        return response()->json([
            'message' => 'Workspace berhasil dihapus.',
        ]);
    }
}
