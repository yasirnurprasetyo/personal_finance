<?php

namespace App\Models;

use App\Enums\AssetStatus;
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
    'asset_code',
    'name',
    'asset_category',
    'description',
    'acquisition_date',
    'acquisition_cost',
    'current_value',
    'carrying_amount',
    'asset_coa_id',
    'acquisition_method',
    'registration_mode',
    'is_historical',
    'opening_journal_entry_id',
    'location',
    'related_party_id',
    'status',
    'disposed_at',
    'disposal_notes',
    'notes',
    'created_by',
])]
class Asset extends Model
{
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::deleting(function (Asset $asset): void {
            if ($asset->hasAccountingHistory()) {
                throw new LogicException('Aset yang memiliki riwayat akuntansi tidak dapat dihapus secara fisik.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'acquisition_date' => 'date:Y-m-d',
            'disposed_at' => 'date:Y-m-d',
            'acquisition_cost' => 'decimal:2',
            'current_value' => 'decimal:2',
            'carrying_amount' => 'decimal:2',
            'is_historical' => 'boolean',
            'status' => AssetStatus::class,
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
    public function assetCoa(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'asset_coa_id');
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
    public function openingJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'opening_journal_entry_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<AssetEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(AssetEvent::class)->orderBy('event_date')->orderBy('created_at');
    }

    /**
     * @return HasMany<AssetAuditEvent, $this>
     */
    public function auditEvents(): HasMany
    {
        return $this->hasMany(AssetAuditEvent::class, 'asset_id')->orderBy('event_timestamp');
    }

    public function isDisposed(): bool
    {
        return $this->status === AssetStatus::DISPOSED;
    }

    public function hasAccountingHistory(): bool
    {
        return $this->opening_journal_entry_id !== null
            || $this->events()->whereNotNull('journal_entry_id')->exists();
    }

    /**
     * @param  Builder<Asset>  $query
     * @return Builder<Asset>
     */
    public function scopeForWorkspace(Builder $query, Workspace|string $workspace): Builder
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;

        return $query->where('workspace_id', $workspaceId);
    }
}
