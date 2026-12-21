<?php

namespace App\Policies;

use App\Models\FinancialTransaction;
use App\Models\User;
use App\Models\Workspace;

class FinancialTransactionPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function view(User $user, FinancialTransaction $transaction): bool
    {
        return $transaction->workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function update(User $user, FinancialTransaction $transaction): bool
    {
        return $transaction->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function delete(User $user, FinancialTransaction $transaction): bool
    {
        return $transaction->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function post(User $user, FinancialTransaction $transaction): bool
    {
        return $transaction->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }
}
