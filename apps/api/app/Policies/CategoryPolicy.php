<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use App\Models\Workspace;

class CategoryPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canReadMasterData() ?? false;
    }

    public function view(User $user, Category $category): bool
    {
        return $category->workspace->roleFor($user)?->canReadMasterData() ?? false;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $workspace->roleFor($user)?->canManageMasterData() ?? false;
    }

    public function update(User $user, Category $category): bool
    {
        return $category->workspace->roleFor($user)?->canManageMasterData() ?? false;
    }

    public function delete(User $user, Category $category): bool
    {
        return $category->workspace->roleFor($user)?->canManageMasterData() ?? false;
    }
}
