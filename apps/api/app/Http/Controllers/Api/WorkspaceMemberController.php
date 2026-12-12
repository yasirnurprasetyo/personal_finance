<?php

namespace App\Http\Controllers\Api;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspace\TransferOwnershipRequest;
use App\Http\Requests\Workspace\UpdateWorkspaceMemberRoleRequest;
use App\Http\Resources\WorkspaceMemberResource;
use App\Http\Resources\WorkspaceResource;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\WorkspaceMembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WorkspaceMemberController extends Controller
{
    public function __construct(
        private readonly WorkspaceMembershipService $membershipService,
    ) {}

    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('viewMembers', $workspace);

        $members = $workspace->members()
            ->with('user')
            ->orderBy('joined_at')
            ->get();

        return response()->json([
            'members' => WorkspaceMemberResource::collection($members),
        ]);
    }

    public function update(
        UpdateWorkspaceMemberRoleRequest $request,
        Workspace $workspace,
        WorkspaceMember $member,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $newRole = WorkspaceRole::from((string) $request->validated('role'));

        $updatedMember = $this->membershipService->changeMemberRole(
            workspace: $workspace,
            member: $member,
            newRole: $newRole,
            actor: $actor,
        );

        return response()->json([
            'message' => 'Peran anggota berhasil diperbarui.',
            'member' => new WorkspaceMemberResource($updatedMember),
        ]);
    }

    public function destroy(
        Request $request,
        Workspace $workspace,
        WorkspaceMember $member,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $this->membershipService->removeMember(
            workspace: $workspace,
            member: $member,
            actor: $actor,
        );

        return response()->json([
            'message' => 'Anggota berhasil dihapus dari workspace.',
        ]);
    }

    public function transferOwnership(
        TransferOwnershipRequest $request,
        Workspace $workspace,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $targetUserId = (string) $request->validated('target_user_id');

        $updatedWorkspace = $this->membershipService->transferOwnership(
            workspace: $workspace,
            targetUserId: $targetUserId,
            actor: $actor,
        );

        return response()->json([
            'message' => 'Kepemilikan workspace berhasil ditransfer.',
            'workspace' => new WorkspaceResource($updatedWorkspace),
        ]);
    }
}
