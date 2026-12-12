<?php

namespace App\Policies;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;

class WorkspaceMemberPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canViewMembers() ?? false;
    }

    public function updateRole(User $user, WorkspaceMember $targetMember, WorkspaceRole $newRole): bool
    {
        $actorMember = $targetMember->workspace->memberFor($user);
        if ($actorMember === null) {
            return false;
        }

        $isSelf = $actorMember->id === $targetMember->id || $targetMember->user_id === $user->id;

        return $actorMember->role->canAssignRole($targetMember->role, $newRole, $isSelf);
    }

    public function remove(User $user, WorkspaceMember $targetMember): bool
    {
        $actorMember = $targetMember->workspace->memberFor($user);
        if ($actorMember === null) {
            return false;
        }

        $isSelf = $actorMember->id === $targetMember->id || $targetMember->user_id === $user->id;

        return $actorMember->role->canRemoveMember($targetMember->role, $isSelf);
    }
}
