<?php

namespace App\Models;

use App\Enums\LiabilityStatus;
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
    'liability_code',
    'name',
    'liability_type',
    'creditor_name',
    'related_party_id',
    'liability_coa_id',
    'initial_amount',
    'outstanding_amount',
    'start_date',
    'due_date',
    'interest_rate',
    'description',
    'registration_mode',
    'is_historical',
    'opening_journal_entry_id',
    'status',
    'created_by',
])]
class Liability extends Model
{
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::deleting(function (Liability $liability): void {
            if ($liability->hasAccountingHistory()) {
                throw new LogicException('Kewajiban yang memiliki riwayat akuntansi tidak dapat dihapus secara fisik.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'initial_amount' => 'decimal:2',
            'outstanding_amount' => 'decimal:2',
            'interest_rate' => 'decimal:4',
            'is_historical' => 'boolean',
            'status' => LiabilityStatus::class,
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
    public function liabilityCoa(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'liability_coa_id');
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
     * @return HasMany<LiabilityEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(LiabilityEvent::class)->orderBy('event_date')->orderBy('created_at');
    }

    /**
     * @return HasMany<LiabilityAuditEvent, $this>
     */
    public function auditEvents(): HasMany
    {
        return $this->hasMany(LiabilityAuditEvent::class, 'liability_id')->orderBy('event_timestamp');
    }

    public function isPaidOff(): bool
    {
        return $this->status === LiabilityStatus::PAID_OFF;
    }

    public function hasAccountingHistory(): bool
    {
        return $this->opening_journal_entry_id !== null
            || $this->events()->whereNotNull('journal_entry_id')->exists();
    }

    /**
     * @param  Builder<Liability>  $query
     * @return Builder<Liability>
     */
    public function scopeForWorkspace(Builder $query, Workspace|string $workspace): Builder
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;

        return $query->where('workspace_id', $workspaceId);
    }
}
