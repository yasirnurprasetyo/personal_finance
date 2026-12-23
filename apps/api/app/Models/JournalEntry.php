<?php

namespace App\Models;

use App\Enums\JournalAuditEventType;
use App\Enums\JournalStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

#[Fillable([
    'workspace_id',
    'journal_number',
    'journal_date',
    'description',
    'reference_number',
    'status',
    'total_debit',
    'total_credit',
    'created_by',
    'posted_by',
    'posted_at',
    'reversal_of_id',
    'reversed_at',
    'reversed_by',
])]
class JournalEntry extends Model
{
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::updating(function (JournalEntry $entry): void {
            if ($entry->getRawOriginal('status') !== JournalStatus::POSTED->value) {
                return;
            }

            // Hanya izinkan pencatatan metadata pembalikan awal (reversed_at, reversed_by) satu kali;
            // seluruh kolom akuntansi dan header jurnal tetap immutable sepenuhnya.
            $dirtyKeys = array_keys($entry->getDirty());
            $allowedKeys = ['reversed_at', 'reversed_by', 'updated_at'];
            $hasDisallowedChanges = array_diff($dirtyKeys, $allowedKeys) !== [];
            $alreadyReversed = $entry->getRawOriginal('reversed_at') !== null
                || $entry->getRawOriginal('reversed_by') !== null;

            if ($hasDisallowedChanges || $alreadyReversed) {
                throw new LogicException('Jurnal yang sudah diposting bersifat immutable dan tidak dapat diubah.');
            }
        });

        static::deleting(function (JournalEntry $entry): void {
            if ($entry->getRawOriginal('status') === JournalStatus::POSTED->value) {
                throw new LogicException('Jurnal yang sudah diposting bersifat immutable dan tidak dapat dihapus.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'journal_date' => 'date:Y-m-d',
            'status' => JournalStatus::class,
            'total_debit' => 'decimal:2',
            'total_credit' => 'decimal:2',
            'posted_at' => 'datetime',
            'reversed_at' => 'datetime',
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
     * @return HasMany<JournalEntryLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class)->orderBy('line_number');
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
     * @return BelongsTo<User, $this>
     */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /**
     * Jurnal asal yang dibalik oleh jurnal pembalik ini.
     *
     * @return BelongsTo<JournalEntry, $this>
     */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /**
     * Jurnal pembalik yang membalikkan jurnal asal ini.
     *
     * @return HasOne<JournalEntry, $this>
     */
    public function reversalJournal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    /**
     * @return HasMany<JournalAuditEvent, $this>
     */
    public function auditEvents(): HasMany
    {
        return $this->hasMany(JournalAuditEvent::class, 'journal_id')->orderBy('event_timestamp');
    }

    /**
     * Event audit pembalikan jurnal (jika ada) untuk mengekstrak alasan pembalikan.
     *
     * @return HasOne<JournalAuditEvent, $this>
     */
    public function reversalAuditEvent(): HasOne
    {
        return $this->hasOne(JournalAuditEvent::class, 'journal_id')
            ->where('event_type', JournalAuditEventType::JOURNAL_REVERSED->value)
            ->latestOfMany('event_timestamp');
    }

    /**
     * @return HasOne<FinancialTransaction, $this>
     */
    public function financialTransaction(): HasOne
    {
        return $this->hasOne(FinancialTransaction::class, 'journal_entry_id');
    }

    public function isDraft(): bool
    {
        return $this->status === JournalStatus::DRAFT;
    }

    public function isPosted(): bool
    {
        return $this->status === JournalStatus::POSTED;
    }

    public function isReversed(): bool
    {
        if ($this->reversed_at !== null) {
            return true;
        }

        if ($this->relationLoaded('reversalJournal')) {
            return $this->reversalJournal !== null;
        }

        return false;
    }

    public function isReversal(): bool
    {
        return $this->reversal_of_id !== null;
    }

    public function derivedState(): ?string
    {
        return $this->isReversed() ? 'DIBALIKKAN' : null;
    }

    public function reversalReason(): ?string
    {
        if ($this->relationLoaded('reversalAuditEvent') && $this->reversalAuditEvent !== null) {
            $reason = $this->reversalAuditEvent->metadata['reason'] ?? null;
            if (is_string($reason) && trim($reason) !== '') {
                return trim($reason);
            }
        }

        if ($this->relationLoaded('reversalJournal') && $this->reversalJournal !== null) {
            if (preg_match('/^Pembalikan\s+[^:]+:\s*(.+)$/u', $this->reversalJournal->description, $matches) === 1) {
                return trim($matches[1]);
            }
        }

        return null;
    }

    /**
     * Batasi query jurnal hanya pada workspace tertentu.
     *
     * @param  Builder<JournalEntry>  $query
     * @return Builder<JournalEntry>
     */
    public function scopeForWorkspace(Builder $query, Workspace|string $workspace): Builder
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;

        return $query->where('workspace_id', $workspaceId);
    }
}
