<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\CashBankAccountType;
use App\Models\Account;
use App\Models\CashBankAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\HierarchyHelper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CashBankAccountService
{
    public function __construct(
        private readonly MasterDataUsageChecker $usageChecker,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, CashBankAccount>
     */
    public function list(Workspace $workspace, array $filters): LengthAwarePaginator
    {
        $query = CashBankAccount::query()
            ->forWorkspace($workspace)
            ->with('linkedCoa')
            ->orderBy('name');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.HierarchyHelper::escapeLike(Str::lower($search)).'%';
            $query->where(function ($subQuery) use ($like): void {
                $subQuery->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(COALESCE(institution_name, '')) LIKE ?", [$like]);
            });
        }

        if (isset($filters['account_type']) && $filters['account_type'] !== null && $filters['account_type'] !== '') {
            $accountType = $filters['account_type'] instanceof CashBankAccountType
                ? $filters['account_type']
                : CashBankAccountType::from((string) $filters['account_type']);
            $query->where('account_type', $accountType->value);
        }

        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 50;
        $perPage = max(1, min(100, $perPage));

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Workspace $workspace, array $data, User $actor): CashBankAccount
    {
        $linkedCoaId = (string) $data['linked_coa_id'];
        $accountType = CashBankAccountType::from((string) $data['account_type']);

        return DB::transaction(function () use ($workspace, $data, $linkedCoaId, $accountType, $actor): CashBankAccount {
            $this->assertValidLinkedCoa($workspace->id, $linkedCoaId);

            $account = CashBankAccount::query()->create([
                'workspace_id' => $workspace->id,
                'linked_coa_id' => $linkedCoaId,
                'name' => (string) $data['name'],
                'account_type' => $accountType,
                'institution_name' => $data['institution_name'] ?? null,
                'account_number' => $data['account_number'] ?? null,
                'description' => $data['description'] ?? null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            Log::info('cash_bank.created', [
                'workspace_id' => $workspace->id,
                'cash_bank_account_id' => $account->id,
                'linked_coa_id' => $account->linked_coa_id,
                'account_type' => $account->account_type->value,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $account->load('linkedCoa');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Workspace $workspace,
        CashBankAccount $account,
        array $data,
        User $actor,
    ): CashBankAccount {
        if ($account->workspace_id !== $workspace->id) {
            abort(404, 'Akun Kas & Bank tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $account, $data, $actor): CashBankAccount {
            /** @var CashBankAccount $locked */
            $locked = CashBankAccount::query()
                ->where('id', $account->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $linkedCoaId = array_key_exists('linked_coa_id', $data)
                ? (string) $data['linked_coa_id']
                : $locked->linked_coa_id;

            $this->assertValidLinkedCoa($workspace->id, $linkedCoaId, $locked->id);

            $locked->linked_coa_id = $linkedCoaId;

            if (array_key_exists('name', $data)) {
                $locked->name = (string) $data['name'];
            }
            if (array_key_exists('account_type', $data)) {
                $locked->account_type = CashBankAccountType::from((string) $data['account_type']);
            }
            if (array_key_exists('institution_name', $data)) {
                $locked->institution_name = $data['institution_name'];
            }
            if (array_key_exists('account_number', $data)) {
                $locked->account_number = $data['account_number'];
            }
            if (array_key_exists('description', $data)) {
                $locked->description = $data['description'];
            }
            if (array_key_exists('is_active', $data)) {
                $locked->is_active = (bool) $data['is_active'];
            }

            $locked->save();

            Log::info('cash_bank.updated', [
                'workspace_id' => $workspace->id,
                'cash_bank_account_id' => $locked->id,
                'linked_coa_id' => $locked->linked_coa_id,
                'account_type' => $locked->account_type->value,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $locked->load('linkedCoa');
        });
    }

    public function delete(Workspace $workspace, CashBankAccount $account, User $actor): void
    {
        if ($account->workspace_id !== $workspace->id) {
            abort(404, 'Akun Kas & Bank tidak ditemukan pada workspace ini.');
        }

        DB::transaction(function () use ($workspace, $account, $actor): void {
            /** @var CashBankAccount $locked */
            $locked = CashBankAccount::query()
                ->where('id', $account->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->usageChecker->isCashBankAccountUsed($locked)) {
                throw ValidationException::withMessages([
                    'cash_bank' => ['Akun Kas & Bank sudah digunakan pada transaksi sehingga tidak dapat dihapus. Nonaktifkan statusnya (is_active = false) sebagai gantinya.'],
                ]);
            }

            $accountId = $locked->id;
            $linkedCoaId = $locked->linked_coa_id;
            $locked->delete();

            Log::info('cash_bank.deleted', [
                'workspace_id' => $workspace->id,
                'cash_bank_account_id' => $accountId,
                'linked_coa_id' => $linkedCoaId,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);
        });
    }

    private function assertValidLinkedCoa(
        string $workspaceId,
        string $linkedCoaId,
        ?string $ignoreCashBankId = null,
    ): void {
        /** @var Account|null $coa */
        $coa = Account::query()
            ->where('workspace_id', $workspaceId)
            ->where('id', $linkedCoaId)
            ->first();

        if ($coa === null) {
            throw ValidationException::withMessages([
                'linked_coa_id' => ['Akun COA yang ditautkan tidak ditemukan pada workspace ini.'],
            ]);
        }

        if ($coa->account_type !== AccountType::ASSET) {
            throw ValidationException::withMessages([
                'linked_coa_id' => ['Akun Kas & Bank hanya dapat ditautkan ke akun COA bertipe ASSET.'],
            ]);
        }

        $duplicateQuery = CashBankAccount::query()
            ->where('linked_coa_id', $linkedCoaId);

        if ($ignoreCashBankId !== null) {
            $duplicateQuery->where('id', '!=', $ignoreCashBankId);
        }

        if ($duplicateQuery->exists()) {
            throw ValidationException::withMessages([
                'linked_coa_id' => ['Akun COA ini sudah ditautkan ke akun Kas & Bank lain.'],
            ]);
        }
    }
}
