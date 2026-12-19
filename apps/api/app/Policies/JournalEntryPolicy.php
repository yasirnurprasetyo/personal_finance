<?php

namespace App\Policies;

use App\Models\JournalEntry;
use App\Models\User;
use App\Models\Workspace;

class JournalEntryPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function view(User $user, JournalEntry $journal): bool
    {
        return $journal->workspace->roleFor($user)?->canReadFinancialRecords() ?? false;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function update(User $user, JournalEntry $journal): bool
    {
        return $journal->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function delete(User $user, JournalEntry $journal): bool
    {
        return $journal->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function post(User $user, JournalEntry $journal): bool
    {
        return $journal->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }

    public function reverse(User $user, JournalEntry $journal): bool
    {
        return $journal->workspace->roleFor($user)?->canManageFinancialRecords() ?? false;
    }
}
