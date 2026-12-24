<?php

namespace App\Policies;

use App\Models\SavingsGoal;
use App\Models\User;
use App\Models\Workspace;

class SavingsGoalPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function view(User $user, SavingsGoal $goal): bool
    {
        return $goal->workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function update(User $user, SavingsGoal $goal): bool
    {
        return $goal->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function delete(User $user, SavingsGoal $goal): bool
    {
        return $goal->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }
}
