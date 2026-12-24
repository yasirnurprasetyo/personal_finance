<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\NormalBalance;
use App\Models\Account;
use App\Models\User;
use App\Models\Workspace;
use App\Support\HierarchyHelper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Account>|Collection<int, Account>
     */
    public function list(Workspace $workspace, array $filters): LengthAwarePaginator|Collection
    {
        $query = Account::query()
            ->forWorkspace($workspace)
            ->with('parent')
            ->withCount('children')
            ->orderBy('code');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.HierarchyHelper::escapeLike(Str::lower($search)).'%';
            $query->where(function ($subQuery) use ($like): void {
                $subQuery->whereRaw('LOWER(code) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$like]);
            });
        }

        if (isset($filters['account_type']) && $filters['account_type'] !== null && $filters['account_type'] !== '') {
            $accountType = $filters['account_type'] instanceof AccountType
                ? $filters['account_type']
                : AccountType::from((string) $filters['account_type']);
            $query->where('account_type', $accountType->value);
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
            /** @var Collection<int, Account> $items */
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
    public function create(Workspace $workspace, array $data, User $actor): Account
    {
        $code = (string) $data['code'];
        $accountType = AccountType::from((string) $data['account_type']);
        $normalBalance = NormalBalance::from((string) $data['normal_balance']);
        $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' ? (string) $data['parent_id'] : null;

        $this->assertNormalBalanceMatches($accountType, $normalBalance);

        return DB::transaction(function () use ($workspace, $data, $code, $accountType, $normalBalance, $parentId, $actor): Account {
            $this->assertUniqueCode($workspace->id, $code);

            if ($parentId !== null) {
                $this->assertValidParent($workspace->id, $parentId);
            }

            $account = Account::query()->create([
                'workspace_id' => $workspace->id,
                'code' => $code,
                'name' => (string) $data['name'],
                'account_type' => $accountType,
                'normal_balance' => $normalBalance,
                'parent_id' => $parentId,
                'description' => $data['description'] ?? null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'is_system' => false,
            ]);

            Log::info('coa.account_created', [
                'workspace_id' => $workspace->id,
                'account_id' => $account->id,
                'code' => $account->code,
                'account_type' => $account->account_type->value,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $account->load(['parent', 'children'])->loadCount('children');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Workspace $workspace, Account $account, array $data, User $actor): Account
    {
        if ($account->workspace_id !== $workspace->id) {
            abort(404, 'Akun tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $account, $data, $actor): Account {
            /** @var Account $locked */
            $locked = Account::query()
                ->where('id', $account->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $code = array_key_exists('code', $data) ? (string) $data['code'] : $locked->code;
            $accountType = array_key_exists('account_type', $data)
                ? AccountType::from((string) $data['account_type'])
                : $locked->account_type;
            $normalBalance = array_key_exists('normal_balance', $data)
                ? NormalBalance::from((string) $data['normal_balance'])
                : $locked->normal_balance;

            $parentId = array_key_exists('parent_id', $data)
                ? ($data['parent_id'] !== null && $data['parent_id'] !== '' ? (string) $data['parent_id'] : null)
                : $locked->parent_id;

            $this->assertNormalBalanceMatches($accountType, $normalBalance);
            $this->assertUniqueCode($workspace->id, $code, $locked->id);

            if ($accountType !== $locked->account_type) {
                $hasIncompatibleCategory = $locked->linkedCategories()
                    ->where('type', '!=', $accountType->value)
                    ->exists();

                if ($hasIncompatibleCategory) {
                    throw ValidationException::withMessages([
                        'account_type' => ['Tipe akun tidak dapat diubah karena masih terhubung dengan kategori bertipe berbeda.'],
                    ]);
                }

                if ($accountType !== AccountType::ASSET && $locked->cashBankAccount()->exists()) {
                    throw ValidationException::withMessages([
                        'account_type' => ['Tipe akun tidak dapat diubah karena masih terhubung dengan akun Kas & Bank.'],
                    ]);
                }
            }

            if ($parentId !== null) {
                $this->assertValidParent($workspace->id, $parentId, $locked->id);
            }

            $locked->code = $code;
            if (array_key_exists('name', $data)) {
                $locked->name = (string) $data['name'];
            }
            $locked->account_type = $accountType;
            $locked->normal_balance = $normalBalance;
            $locked->parent_id = $parentId;
            if (array_key_exists('description', $data)) {
                $locked->description = $data['description'];
            }
            if (array_key_exists('is_active', $data)) {
                $locked->is_active = (bool) $data['is_active'];
            }

            $locked->save();

            Log::info('coa.account_updated', [
                'workspace_id' => $workspace->id,
                'account_id' => $locked->id,
                'code' => $locked->code,
                'account_type' => $locked->account_type->value,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $locked->load(['parent', 'children'])->loadCount('children');
        });
    }

    public function delete(Workspace $workspace, Account $account, User $actor): void
    {
        if ($account->workspace_id !== $workspace->id) {
            abort(404, 'Akun tidak ditemukan pada workspace ini.');
        }

        DB::transaction(function () use ($workspace, $account, $actor): void {
            /** @var Account $locked */
            $locked = Account::query()
                ->where('id', $account->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->is_system) {
                throw ValidationException::withMessages([
                    'account' => ['Akun sistem tidak dapat dihapus.'],
                ]);
            }

            if ($locked->children()->exists()) {
                throw ValidationException::withMessages([
                    'account' => ['Akun yang masih memiliki sub-akun tidak dapat dihapus.'],
                ]);
            }

            if ($locked->linkedCategories()->exists()) {
                throw ValidationException::withMessages([
                    'account' => ['Akun yang masih ditautkan ke kategori tidak dapat dihapus.'],
                ]);
            }

            if ($locked->cashBankAccount()->exists()) {
                throw ValidationException::withMessages([
                    'account' => ['Akun yang masih ditautkan ke akun Kas & Bank tidak dapat dihapus.'],
                ]);
            }

            if ($locked->journalEntryLines()->exists()) {
                throw ValidationException::withMessages([
                    'account' => ['Akun yang sudah digunakan pada baris jurnal tidak dapat dihapus.'],
                ]);
            }

            if ($locked->assets()->exists()) {
                throw ValidationException::withMessages([
                    'account' => ['Akun yang masih ditautkan ke data aset tidak dapat dihapus.'],
                ]);
            }

            if ($locked->liabilities()->exists()) {
                throw ValidationException::withMessages([
                    'account' => ['Akun yang masih ditautkan ke data kewajiban tidak dapat dihapus.'],
                ]);
            }

            $accountId = $locked->id;
            $code = $locked->code;
            $locked->delete();

            Log::info('coa.account_deleted', [
                'workspace_id' => $workspace->id,
                'account_id' => $accountId,
                'code' => $code,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);
        });
    }

    private function assertNormalBalanceMatches(AccountType $accountType, NormalBalance $normalBalance): void
    {
        if (! $accountType->matchesNormalBalance($normalBalance)) {
            $expected = $accountType->expectedNormalBalance()->value;
            throw ValidationException::withMessages([
                'normal_balance' => ["Saldo normal untuk tipe akun {$accountType->value} harus {$expected}."],
            ]);
        }
    }

    private function assertUniqueCode(string $workspaceId, string $code, ?string $ignoreId = null): void
    {
        $query = Account::query()
            ->where('workspace_id', $workspaceId)
            ->whereRaw('LOWER(code) = ?', [Str::lower($code)]);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'code' => ['Kode akun sudah digunakan pada workspace ini.'],
            ]);
        }
    }

    private function assertValidParent(string $workspaceId, string $parentId, ?string $currentAccountId = null): void
    {
        if ($currentAccountId !== null && $parentId === $currentAccountId) {
            throw ValidationException::withMessages([
                'parent_id' => ['Akun tidak dapat menjadi induk bagi dirinya sendiri.'],
            ]);
        }

        $parentExists = Account::query()
            ->where('workspace_id', $workspaceId)
            ->where('id', $parentId)
            ->exists();

        if (! $parentExists) {
            throw ValidationException::withMessages([
                'parent_id' => ['Akun induk tidak valid atau tidak ditemukan pada workspace ini.'],
            ]);
        }

        if ($currentAccountId !== null && HierarchyHelper::wouldCreateCycle(Account::class, $workspaceId, $currentAccountId, $parentId)) {
            throw ValidationException::withMessages([
                'parent_id' => ['Hierarki melingkar (circular hierarchy) tidak diperbolehkan.'],
            ]);
        }
    }
}
