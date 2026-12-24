<?php

namespace App\Policies;

use App\Models\Budget;
use App\Models\User;
use App\Models\Workspace;

class BudgetPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function view(User $user, Budget $budget): bool
    {
        return $budget->workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function update(User $user, Budget $budget): bool
    {
        return $budget->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function delete(User $user, Budget $budget): bool
    {
        return $budget->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }
}
