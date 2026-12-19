<?php

namespace App\Models;

use App\Enums\JournalStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'journal_entry_id',
    'account_id',
    'description',
    'debit',
    'credit',
    'line_number',
])]
class JournalEntryLine extends Model
{
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        $guardImmutable = function (JournalEntryLine $line): void {
            $status = JournalEntry::query()
                ->where('id', $line->journal_entry_id)
                ->value('status');

            $statusValue = $status instanceof JournalStatus ? $status->value : $status;

            if ($statusValue === JournalStatus::POSTED->value) {
                throw new LogicException('Baris jurnal pada jurnal yang sudah diposting bersifat immutable.');
            }
        };

        static::creating($guardImmutable);
        static::updating($guardImmutable);
        static::deleting($guardImmutable);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
            'line_number' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
