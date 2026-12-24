<?php

namespace App\Policies;

use App\Models\Liability;
use App\Models\User;
use App\Models\Workspace;

class LiabilityPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function view(User $user, Liability $liability): bool
    {
        return $liability->workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function update(User $user, Liability $liability): bool
    {
        return $liability->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function recordEvent(User $user, Liability $liability): bool
    {
        return $liability->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function repay(User $user, Liability $liability): bool
    {
        return $liability->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }
}
