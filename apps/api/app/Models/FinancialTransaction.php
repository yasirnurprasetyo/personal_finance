<?php

namespace App\Models;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable([
    'workspace_id',
    'transaction_number',
    'transaction_type',
    'transaction_date',
    'amount',
    'category_id',
    'cash_bank_account_id',
    'source_account_id',
    'destination_account_id',
    'payment_method_id',
    'related_party_id',
    'journal_entry_id',
    'description',
    'reference_number',
    'status',
    'created_by',
    'posted_by',
    'posted_at',
])]
class FinancialTransaction extends Model
{
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::updating(function (FinancialTransaction $transaction): void {
            if ($transaction->getRawOriginal('status') === TransactionStatus::POSTED->value) {
                throw new LogicException('Transaksi yang sudah diposting bersifat immutable dan tidak dapat diubah.');
            }
        });

        static::deleting(function (FinancialTransaction $transaction): void {
            if ($transaction->getRawOriginal('status') === TransactionStatus::POSTED->value) {
                throw new LogicException('Transaksi yang sudah diposting bersifat immutable dan tidak dapat dihapus.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transaction_type' => TransactionType::class,
            'transaction_date' => 'date:Y-m-d',
            'amount' => 'decimal:2',
            'status' => TransactionStatus::class,
            'posted_at' => 'datetime',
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
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<CashBankAccount, $this>
     */
    public function cashBankAccount(): BelongsTo
    {
        return $this->belongsTo(CashBankAccount::class, 'cash_bank_account_id');
    }

    /**
     * @return BelongsTo<CashBankAccount, $this>
     */
    public function sourceAccount(): BelongsTo
    {
        return $this->belongsTo(CashBankAccount::class, 'source_account_id');
    }

    /**
     * @return BelongsTo<CashBankAccount, $this>
     */
    public function destinationAccount(): BelongsTo
    {
        return $this->belongsTo(CashBankAccount::class, 'destination_account_id');
    }

    /**
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * @return BelongsTo<RelatedParty, $this>
     */
    public function relatedParty(): BelongsTo
    {
        return $this->belongsTo(RelatedParty::class);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * @return HasMany<TransactionAuditEvent, $this>
     */
    public function auditEvents(): HasMany
    {
        return $this->hasMany(TransactionAuditEvent::class, 'transaction_id')->orderBy('event_timestamp');
    }

    /**
     * @return HasMany<SavingsGoalContribution, $this>
     */
    public function savingsContributions(): HasMany
    {
        return $this->hasMany(SavingsGoalContribution::class, 'transfer_transaction_id');
    }

    public function isDraft(): bool
    {
        return $this->status === TransactionStatus::DRAFT;
    }

    public function isPosted(): bool
    {
        return $this->status === TransactionStatus::POSTED;
    }

    /**
     * Batasi query transaksi hanya pada workspace tertentu.
     *
     * @param  Builder<FinancialTransaction>  $query
     * @return Builder<FinancialTransaction>
     */
    public function scopeForWorkspace(Builder $query, Workspace|string $workspace): Builder
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;

        return $query->where('workspace_id', $workspaceId);
    }
}
