<?php

namespace App\Policies;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;

class WorkspacePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user) !== null;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canUpdateWorkspace() ?? false;
    }

    public function delete(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user) === WorkspaceRole::OWNER
            && $workspace->owner_id === $user->id;
    }

    public function viewMembers(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canViewMembers() ?? false;
    }

    public function manageMembers(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canManageMembers() ?? false;
    }

    public function transferOwnership(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user) === WorkspaceRole::OWNER
            && $workspace->owner_id === $user->id;
    }

    public function manageFinancialRecords(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function readFinancialRecords(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function manageMasterData(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canManageMasterData() ?? false;
    }

    public function readMasterData(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canReadMasterData() ?? false;
    }
}
