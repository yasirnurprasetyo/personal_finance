<?php

namespace App\Models;

use App\Enums\AssetEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'workspace_id',
    'asset_id',
    'event_type',
    'event_date',
    'amount',
    'counterpart_coa_id',
    'cash_bank_account_id',
    'liability_id',
    'journal_entry_id',
    'is_opening_balance',
    'adjustment_direction',
    'description',
    'created_by',
])]
class AssetEvent extends Model
{
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::updating(function (AssetEvent $event): void {
            if ($event->getRawOriginal('journal_entry_id') !== null) {
                throw new LogicException('Peristiwa aset yang telah memposting jurnal bersifat immutable dan tidak dapat diubah.');
            }
        });

        static::deleting(function (AssetEvent $event): void {
            if ($event->getRawOriginal('journal_entry_id') !== null) {
                throw new LogicException('Peristiwa aset yang telah memposting jurnal bersifat immutable dan tidak dapat dihapus.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_type' => AssetEventType::class,
            'event_date' => 'date:Y-m-d',
            'amount' => 'decimal:2',
            'is_opening_balance' => 'boolean',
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
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function counterpartCoa(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'counterpart_coa_id');
    }

    /**
     * @return BelongsTo<CashBankAccount, $this>
     */
    public function cashBankAccount(): BelongsTo
    {
        return $this->belongsTo(CashBankAccount::class, 'cash_bank_account_id');
    }

    /**
     * @return BelongsTo<Liability, $this>
     */
    public function liability(): BelongsTo
    {
        return $this->belongsTo(Liability::class);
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
     * @param  Builder<AssetEvent>  $query
     * @return Builder<AssetEvent>
     */
    public function scopeForWorkspace(Builder $query, Workspace|string $workspace): Builder
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;

        return $query->where('workspace_id', $workspaceId);
    }
}
