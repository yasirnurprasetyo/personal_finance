<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\CashBankAccount;
use App\Models\Liability;
use App\Models\RelatedParty;
use Illuminate\Validation\ValidationException;

class LiabilityValidationService
{
    public function assertUniqueLiabilityCode(string $workspaceId, string $code, ?string $ignoreId = null): void
    {
        $query = Liability::query()
            ->where('workspace_id', $workspaceId)
            ->whereRaw('LOWER(liability_code) = LOWER(?)', [$code]);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'liability_code' => ['Kode kewajiban sudah digunakan pada workspace ini.'],
            ]);
        }
    }

    public function resolveActiveLiabilityCoa(string $workspaceId, string $accountId, string $field = 'liability_coa_id'): Account
    {
        $account = Account::query()
            ->where('id', $accountId)
            ->where('workspace_id', $workspaceId)
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                $field => ['Akun COA kewajiban tidak ditemukan pada workspace aktif.'],
            ]);
        }

        if (! $account->is_active) {
            throw ValidationException::withMessages([
                $field => ['Akun COA kewajiban harus berstatus aktif.'],
            ]);
        }

        if ($account->account_type !== AccountType::LIABILITY) {
            throw ValidationException::withMessages([
                $field => ['Akun COA kewajiban harus bertipe LIABILITY.'],
            ]);
        }

        return $account;
    }

    public function resolveActiveCoa(
        string $workspaceId,
        string $accountId,
        ?AccountType $expectedType = null,
        string $field = 'counterpart_coa_id',
    ): Account {
        $account = Account::query()
            ->where('id', $accountId)
            ->where('workspace_id', $workspaceId)
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                $field => ['Akun COA tidak ditemukan pada workspace aktif.'],
            ]);
        }

        if (! $account->is_active) {
            throw ValidationException::withMessages([
                $field => ['Akun COA harus berstatus aktif.'],
            ]);
        }

        if ($expectedType !== null && $account->account_type !== $expectedType) {
            throw ValidationException::withMessages([
                $field => ["Akun COA harus bertipe {$expectedType->value}."],
            ]);
        }

        return $account;
    }

    public function resolveActiveCashBank(string $workspaceId, string $cashBankId, string $field = 'cash_bank_account_id'): CashBankAccount
    {
        /** @var CashBankAccount|null $account */
        $account = CashBankAccount::query()
            ->where('id', $cashBankId)
            ->where('workspace_id', $workspaceId)
            ->with('linkedCoa')
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                $field => ['Akun Kas & Bank tidak ditemukan pada workspace aktif.'],
            ]);
        }

        if (! $account->is_active) {
            throw ValidationException::withMessages([
                $field => ['Akun Kas & Bank harus berstatus aktif.'],
            ]);
        }

        if ($account->linkedCoa === null || $account->linkedCoa->workspace_id !== $workspaceId || ! $account->linkedCoa->is_active || $account->linkedCoa->account_type !== AccountType::ASSET) {
            throw ValidationException::withMessages([
                $field => ['COA terkait pada akun Kas & Bank harus aktif dan bertipe ASSET dalam workspace ini.'],
            ]);
        }

        return $account;
    }

    public function resolveRelatedParty(string $workspaceId, ?string $relatedPartyId, string $field = 'related_party_id'): ?RelatedParty
    {
        if ($relatedPartyId === null || trim($relatedPartyId) === '') {
            return null;
        }

        $party = RelatedParty::query()
            ->where('id', $relatedPartyId)
            ->where('workspace_id', $workspaceId)
            ->first();

        if ($party === null) {
            throw ValidationException::withMessages([
                $field => ['Pihak terkait tidak ditemukan pada workspace aktif.'],
            ]);
        }

        return $party;
    }
}
