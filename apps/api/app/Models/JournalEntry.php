<?php

namespace App\Models;

use App\Enums\JournalStatus;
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
])]
class JournalEntry extends Model
{
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::updating(function (JournalEntry $entry): void {
            if ($entry->getRawOriginal('status') === JournalStatus::POSTED->value) {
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

    public function isDraft(): bool
    {
        return $this->status === JournalStatus::DRAFT;
    }

    public function isPosted(): bool
    {
        return $this->status === JournalStatus::POSTED;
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
