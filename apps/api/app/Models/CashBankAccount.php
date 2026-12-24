<?php

namespace App\Models;

use App\Enums\CashBankAccountType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master data akun Kas & Bank yang tertaut ke akun COA bertipe ASSET.
 *
 * Integrasi modul transaksi mendatang:
 * Tambahkan relasi `transactions(): HasMany` (dengan `ON DELETE RESTRICT` pada tabel transaksi)
 * serta gunakan transaksi/jurnal posted untuk menghitung saldo berjalan — jangan menyimpan saldo manual di tabel ini.
 */
#[Fillable([
    'workspace_id',
    'linked_coa_id',
    'name',
    'account_type',
    'institution_name',
    'account_number',
    'description',
    'is_active',
])]
class CashBankAccount extends Model
{
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'account_type' => CashBankAccountType::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function linkedCoa(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'linked_coa_id');
    }

    /**
     * @return HasMany<FinancialTransaction, $this>
     */
    public function directTransactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class, 'cash_bank_account_id');
    }

    /**
     * @return HasMany<FinancialTransaction, $this>
     */
    public function outgoingTransfers(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class, 'source_account_id');
    }

    /**
     * @return HasMany<FinancialTransaction, $this>
     */
    public function incomingTransfers(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class, 'destination_account_id');
    }

    /**
     * @return HasMany<AssetEvent, $this>
     */
    public function assetEvents(): HasMany
    {
        return $this->hasMany(AssetEvent::class, 'cash_bank_account_id');
    }

    /**
     * @return HasMany<LiabilityEvent, $this>
     */
    public function liabilityEvents(): HasMany
    {
        return $this->hasMany(LiabilityEvent::class, 'cash_bank_account_id');
    }

    /**
     * Masking nomor rekening agar nomor rekening penuh tidak terekspos pada respons API.
     */
    public function maskedAccountNumber(): ?string
    {
        if ($this->account_number === null || $this->account_number === '') {
            return null;
        }

        $length = strlen($this->account_number);
        if ($length <= 4) {
            return '****';
        }

        return '****'.substr($this->account_number, -4);
    }

    /**
     * Batasi query akun kas & bank hanya pada workspace tertentu.
     *
     * @param  Builder<CashBankAccount>  $query
     * @return Builder<CashBankAccount>
     */
    public function scopeForWorkspace(Builder $query, Workspace|string $workspace): Builder
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;

        return $query->where('workspace_id', $workspaceId);
    }
}
