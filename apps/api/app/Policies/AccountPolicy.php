<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\User;
use App\Models\Workspace;

class AccountPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canReadMasterData() ?? false;
    }

    public function view(User $user, Account $account): bool
    {
        return $account->workspace->roleFor($user)?->canReadMasterData() ?? false;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canManageMasterData() ?? false;
    }

    public function update(User $user, Account $account): bool
    {
        return $account->workspace->roleFor($user)?->canManageMasterData() ?? false;
    }

    public function delete(User $user, Account $account): bool
    {
        return $account->workspace->roleFor($user)?->canManageMasterData() ?? false;
    }
}
