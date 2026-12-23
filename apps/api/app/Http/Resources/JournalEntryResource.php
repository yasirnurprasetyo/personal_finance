<?php

namespace App\Http\Resources;

use App\Models\JournalEntry;
use App\Support\DecimalAmount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JournalEntry
 */
class JournalEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $totalDebit = (string) $this->total_debit;
        $totalCredit = (string) $this->total_credit;
        $isReversed = $this->isReversed();

        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'journal_number' => $this->journal_number,
            'journal_date' => $this->journal_date->format('Y-m-d'),
            'description' => $this->description,
            'reference_number' => $this->reference_number,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'derived_state' => $this->derivedState(),
            'is_balanced' => DecimalAmount::equals($totalDebit, $totalCredit),
            'is_reversed' => $isReversed,
            'is_reversal' => $this->isReversal(),
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator', fn (): ?array => $this->creator !== null ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'posted_by' => $this->posted_by,
            'poster' => $this->whenLoaded('poster', fn (): ?array => $this->poster !== null ? [
                'id' => $this->poster->id,
                'name' => $this->poster->name,
            ] : null),
            'posted_at' => $this->posted_at?->toIso8601String(),
            'reversal_of_id' => $this->reversal_of_id,
            'original_journal' => $this->whenLoaded('reverses', fn (): ?array => $this->reverses !== null ? [
                'id' => $this->reverses->id,
                'journal_number' => $this->reverses->journal_number,
                'journal_date' => $this->reverses->journal_date->format('Y-m-d'),
                'description' => $this->reverses->description,
                'status' => $this->reverses->status->value,
            ] : null),
            'reversal_journal_id' => $this->whenLoaded('reversalJournal', fn (): ?string => $this->reversalJournal?->id),
            'reversal_journal' => $this->whenLoaded('reversalJournal', fn (): ?array => $this->reversalJournal !== null ? [
                'id' => $this->reversalJournal->id,
                'journal_number' => $this->reversalJournal->journal_number,
                'journal_date' => $this->reversalJournal->journal_date->format('Y-m-d'),
                'description' => $this->reversalJournal->description,
                'status' => $this->reversalJournal->status->value,
                'posted_at' => $this->reversalJournal->posted_at?->toIso8601String(),
            ] : null),
            'reversed_at' => $this->reversed_at?->toIso8601String(),
            'reversed_by' => $this->reversed_by,
            'reverser' => $this->whenLoaded('reverser', fn (): ?array => $this->reverser !== null ? [
                'id' => $this->reverser->id,
                'name' => $this->reverser->name,
            ] : null),
            'reversal_reason' => $this->when(
                $this->relationLoaded('reversalAuditEvent') || $this->relationLoaded('reversalJournal'),
                fn (): ?string => $this->reversalReason(),
            ),
            'financial_transaction' => $this->whenLoaded('financialTransaction', fn (): ?array => $this->financialTransaction !== null ? [
                'id' => $this->financialTransaction->id,
                'transaction_number' => $this->financialTransaction->transaction_number,
                'transaction_type' => $this->financialTransaction->transaction_type->value,
            ] : null),
            'lines_count' => $this->whenCounted('lines'),
            'lines' => $this->whenLoaded('lines', fn () => JournalEntryLineResource::collection($this->lines)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
