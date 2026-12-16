<?php

namespace App\Policies\Concerns;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;

trait AuthorizesWorkspaceMasterData
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canReadMasterData() ?? false;
    }

    public function view(User $user, Model $record): bool
    {
        /** @var Workspace $workspace */
        $workspace = $record->getRelationValue('workspace');

        return $workspace->roleFor($user)?->canReadMasterData() ?? false;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canManageMasterData() ?? false;
    }

    public function update(User $user, Model $record): bool
    {
        /** @var Workspace $workspace */
        $workspace = $record->getRelationValue('workspace');

        return $workspace->roleFor($user)?->canManageMasterData() ?? false;
    }

    public function delete(User $user, Model $record): bool
    {
        /** @var Workspace $workspace */
        $workspace = $record->getRelationValue('workspace');

        return $workspace->roleFor($user)?->canManageMasterData() ?? false;
    }
}
