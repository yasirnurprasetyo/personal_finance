<?php

namespace App\Services;

use App\Enums\CategoryType;
use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use App\Models\Workspace;
use App\Support\HierarchyHelper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Category>|Collection<int, Category>
     */
    public function list(Workspace $workspace, array $filters): LengthAwarePaginator|Collection
    {
        $query = Category::query()
            ->forWorkspace($workspace)
            ->with(['parent', 'linkedCoa'])
            ->withCount('children')
            ->orderBy('name');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.HierarchyHelper::escapeLike(Str::lower($search)).'%';
            $query->whereRaw('LOWER(name) LIKE ?', [$like]);
        }

        if (isset($filters['type']) && $filters['type'] !== null && $filters['type'] !== '') {
            $type = $filters['type'] instanceof CategoryType
                ? $filters['type']
                : CategoryType::from((string) $filters['type']);
            $query->where('type', $type->value);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        if (! empty($filters['root_only'])) {
            $query->whereNull('parent_id');
        } elseif (isset($filters['parent_id']) && is_string($filters['parent_id']) && $filters['parent_id'] !== '') {
            $query->where('parent_id', $filters['parent_id']);
        }

        if (! empty($filters['tree'])) {
            /** @var Collection<int, Category> $items */
            $items = $query->get();

            return HierarchyHelper::buildTree($items);
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 50;
        $perPage = max(1, min(100, $perPage));

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Workspace $workspace, array $data, User $actor): Category
    {
        $name = (string) $data['name'];
        $type = CategoryType::from((string) $data['type']);
        $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' ? (string) $data['parent_id'] : null;
        $linkedCoaId = isset($data['linked_coa_id']) && $data['linked_coa_id'] !== '' ? (string) $data['linked_coa_id'] : null;

        return DB::transaction(function () use ($workspace, $data, $name, $type, $parentId, $linkedCoaId, $actor): Category {
            $this->assertUniqueName($workspace->id, $type, $name);

            if ($parentId !== null) {
                $this->assertValidParent($workspace->id, $type, $parentId);
            }

            if ($linkedCoaId !== null) {
                $this->assertValidLinkedCoa($workspace->id, $type, $linkedCoaId);
            }

            $category = Category::query()->create([
                'workspace_id' => $workspace->id,
                'name' => $name,
                'type' => $type,
                'parent_id' => $parentId,
                'linked_coa_id' => $linkedCoaId,
                'description' => $data['description'] ?? null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            Log::info('category.created', [
                'workspace_id' => $workspace->id,
                'category_id' => $category->id,
                'type' => $category->type->value,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $category->load(['parent', 'linkedCoa', 'children'])->loadCount('children');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Workspace $workspace, Category $category, array $data, User $actor): Category
    {
        if ($category->workspace_id !== $workspace->id) {
            abort(404, 'Kategori tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $category, $data, $actor): Category {
            /** @var Category $locked */
            $locked = Category::query()
                ->where('id', $category->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $name = array_key_exists('name', $data) ? (string) $data['name'] : $locked->name;
            $type = array_key_exists('type', $data)
                ? CategoryType::from((string) $data['type'])
                : $locked->type;

            $parentId = array_key_exists('parent_id', $data)
                ? ($data['parent_id'] !== null && $data['parent_id'] !== '' ? (string) $data['parent_id'] : null)
                : $locked->parent_id;

            $linkedCoaId = array_key_exists('linked_coa_id', $data)
                ? ($data['linked_coa_id'] !== null && $data['linked_coa_id'] !== '' ? (string) $data['linked_coa_id'] : null)
                : $locked->linked_coa_id;

            if ($type !== $locked->type && $locked->children()->exists()) {
                throw ValidationException::withMessages([
                    'type' => ['Tipe kategori tidak dapat diubah selama masih memiliki sub-kategori.'],
                ]);
            }

            $this->assertUniqueName($workspace->id, $type, $name, $locked->id);

            if ($parentId !== null) {
                $this->assertValidParent($workspace->id, $type, $parentId, $locked->id);
            }

            if ($linkedCoaId !== null) {
                $this->assertValidLinkedCoa($workspace->id, $type, $linkedCoaId);
            }

            $locked->name = $name;
            $locked->type = $type;
            $locked->parent_id = $parentId;
            $locked->linked_coa_id = $linkedCoaId;

            if (array_key_exists('description', $data)) {
                $locked->description = $data['description'];
            }
            if (array_key_exists('is_active', $data)) {
                $locked->is_active = (bool) $data['is_active'];
            }

            $locked->save();

            Log::info('category.updated', [
                'workspace_id' => $workspace->id,
                'category_id' => $locked->id,
                'type' => $locked->type->value,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $locked->load(['parent', 'linkedCoa', 'children'])->loadCount('children');
        });
    }

    public function delete(Workspace $workspace, Category $category, User $actor): void
    {
        if ($category->workspace_id !== $workspace->id) {
            abort(404, 'Kategori tidak ditemukan pada workspace ini.');
        }

        DB::transaction(function () use ($workspace, $category, $actor): void {
            /** @var Category $locked */
            $locked = Category::query()
                ->where('id', $category->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->children()->exists()) {
                throw ValidationException::withMessages([
                    'category' => ['Kategori yang masih memiliki sub-kategori tidak dapat dihapus.'],
                ]);
            }

            if ($locked->transactions()->exists()) {
                throw ValidationException::withMessages([
                    'category' => ['Kategori yang sudah digunakan pada transaksi tidak dapat dihapus. Nonaktifkan statusnya sebagai gantinya.'],
                ]);
            }

            if ($locked->budgetItems()->exists()) {
                throw ValidationException::withMessages([
                    'category' => ['Kategori yang sudah digunakan pada item anggaran tidak dapat dihapus. Nonaktifkan statusnya sebagai gantinya.'],
                ]);
            }

            $categoryId = $locked->id;
            $type = $locked->type->value;
            $locked->delete();

            Log::info('category.deleted', [
                'workspace_id' => $workspace->id,
                'category_id' => $categoryId,
                'type' => $type,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);
        });
    }

    private function assertUniqueName(
        string $workspaceId,
        CategoryType $type,
        string $name,
        ?string $ignoreId = null,
    ): void {
        $query = Category::query()
            ->where('workspace_id', $workspaceId)
            ->where('type', $type->value)
            ->whereRaw('LOWER(name) = ?', [Str::lower($name)]);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'name' => ['Nama kategori sudah digunakan untuk tipe yang sama pada workspace ini.'],
            ]);
        }
    }

    private function assertValidParent(
        string $workspaceId,
        CategoryType $expectedType,
        string $parentId,
        ?string $currentCategoryId = null,
    ): void {
        if ($currentCategoryId !== null && $parentId === $currentCategoryId) {
            throw ValidationException::withMessages([
                'parent_id' => ['Kategori tidak dapat menjadi induk bagi dirinya sendiri.'],
            ]);
        }

        /** @var Category|null $parent */
        $parent = Category::query()
            ->where('workspace_id', $workspaceId)
            ->where('id', $parentId)
            ->first();

        if ($parent === null) {
            throw ValidationException::withMessages([
                'parent_id' => ['Kategori induk tidak valid atau tidak ditemukan pada workspace ini.'],
            ]);
        }

        if ($parent->type !== $expectedType) {
            throw ValidationException::withMessages([
                'parent_id' => ['Kategori induk harus memiliki tipe yang sama.'],
            ]);
        }

        if ($currentCategoryId !== null && HierarchyHelper::wouldCreateCycle(Category::class, $workspaceId, $currentCategoryId, $parentId)) {
            throw ValidationException::withMessages([
                'parent_id' => ['Hierarki melingkar (circular hierarchy) tidak diperbolehkan.'],
            ]);
        }
    }

    private function assertValidLinkedCoa(
        string $workspaceId,
        CategoryType $categoryType,
        string $linkedCoaId,
    ): void {
        /** @var Account|null $account */
        $account = Account::query()
            ->where('workspace_id', $workspaceId)
            ->where('id', $linkedCoaId)
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'linked_coa_id' => ['Akun COA yang ditautkan tidak ditemukan pada workspace ini.'],
            ]);
        }

        if (! $categoryType->isCompatibleWithAccountType($account->account_type)) {
            $expected = $categoryType->expectedAccountType()->value;
            throw ValidationException::withMessages([
                'linked_coa_id' => ["Kategori bertipe {$categoryType->value} hanya dapat ditautkan ke akun bertipe {$expected}."],
            ]);
        }
    }
}
