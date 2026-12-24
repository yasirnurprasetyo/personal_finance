<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\LiabilityStatus;
use App\Models\Account;
use App\Models\Asset;
use App\Models\CashBankAccount;
use App\Models\Liability;
use App\Models\RelatedParty;
use Illuminate\Validation\ValidationException;

class AssetValidationService
{
    public function assertUniqueAssetCode(string $workspaceId, string $assetCode, ?string $ignoreAssetId = null): void
    {
        $query = Asset::query()
            ->where('workspace_id', $workspaceId)
            ->whereRaw('LOWER(asset_code) = LOWER(?)', [$assetCode]);

        if ($ignoreAssetId !== null) {
            $query->where('id', '!=', $ignoreAssetId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'asset_code' => ['Kode aset sudah digunakan pada workspace ini.'],
            ]);
        }
    }

    public function resolveActiveAssetCoa(string $workspaceId, string $accountId, string $field = 'asset_coa_id'): Account
    {
        $account = Account::query()
            ->where('id', $accountId)
            ->where('workspace_id', $workspaceId)
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                $field => ['Akun COA aset tidak ditemukan pada workspace aktif.'],
            ]);
        }

        if (! $account->is_active) {
            throw ValidationException::withMessages([
                $field => ['Akun COA aset harus berstatus aktif.'],
            ]);
        }

        if ($account->account_type !== AccountType::ASSET) {
            throw ValidationException::withMessages([
                $field => ['Akun COA aset harus bertipe ASSET.'],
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
                $field => ['Akun COA lawan tidak ditemukan pada workspace aktif.'],
            ]);
        }

        if (! $account->is_active) {
            throw ValidationException::withMessages([
                $field => ['Akun COA lawan harus berstatus aktif.'],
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

    public function resolveActiveLiability(string $workspaceId, string $liabilityId, string $field = 'liability_id'): Liability
    {
        /** @var Liability|null $liability */
        $liability = Liability::query()
            ->where('id', $liabilityId)
            ->where('workspace_id', $workspaceId)
            ->with('liabilityCoa')
            ->lockForUpdate()
            ->first();

        if ($liability === null) {
            throw ValidationException::withMessages([
                $field => ['Kewajiban tidak ditemukan pada workspace aktif.'],
            ]);
        }

        if ($liability->status !== LiabilityStatus::ACTIVE) {
            throw ValidationException::withMessages([
                $field => ['Kewajiban harus berstatus ACTIVE.'],
            ]);
        }

        if ($liability->liabilityCoa === null || $liability->liabilityCoa->workspace_id !== $workspaceId || ! $liability->liabilityCoa->is_active || $liability->liabilityCoa->account_type !== AccountType::LIABILITY) {
            throw ValidationException::withMessages([
                $field => ['Akun COA kewajiban harus aktif dan bertipe LIABILITY dalam workspace ini.'],
            ]);
        }

        return $liability;
    }
}
