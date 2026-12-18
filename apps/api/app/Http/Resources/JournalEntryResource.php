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

        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'journal_number' => $this->journal_number,
            'journal_date' => $this->journal_date->format('Y-m-d'),
            'description' => $this->description,
            'reference_number' => $this->reference_number,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_balanced' => DecimalAmount::equals($totalDebit, $totalCredit),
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
            'lines_count' => $this->whenCounted('lines'),
            'lines' => $this->whenLoaded('lines', fn () => JournalEntryLineResource::collection($this->lines)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
