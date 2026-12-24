<?php

namespace App\Policies;

use App\Models\Asset;
use App\Models\User;
use App\Models\Workspace;

class AssetPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function view(User $user, Asset $asset): bool
    {
        return $asset->workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function update(User $user, Asset $asset): bool
    {
        return $asset->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function recordEvent(User $user, Asset $asset): bool
    {
        return $asset->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function dispose(User $user, Asset $asset): bool
    {
        return $asset->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }
}
