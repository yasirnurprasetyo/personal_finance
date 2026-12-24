<?php

namespace App\Http\Resources;

use App\Models\AssetEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AssetEvent
 */
class AssetEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'asset_id' => $this->asset_id,
            'event_type' => $this->event_type->value,
            'event_type_label' => $this->event_type->label(),
            'event_date' => $this->event_date->format('Y-m-d'),
            'amount' => (string) $this->amount,
            'is_opening_balance' => $this->is_opening_balance,
            'adjustment_direction' => $this->adjustment_direction,
            'counterpart_coa_id' => $this->counterpart_coa_id,
            'counterpart_coa' => $this->whenLoaded('counterpartCoa', fn (): ?array => $this->counterpartCoa !== null ? [
                'id' => $this->counterpartCoa->id,
                'code' => $this->counterpartCoa->code,
                'name' => $this->counterpartCoa->name,
                'account_type' => $this->counterpartCoa->account_type->value,
            ] : null),
            'cash_bank_account_id' => $this->cash_bank_account_id,
            'cash_bank_account' => $this->whenLoaded('cashBankAccount', fn (): ?array => $this->cashBankAccount !== null ? [
                'id' => $this->cashBankAccount->id,
                'name' => $this->cashBankAccount->name,
                'account_type' => $this->cashBankAccount->account_type->value,
                'account_number' => $this->cashBankAccount->maskedAccountNumber(),
            ] : null),
            'liability_id' => $this->liability_id,
            'liability' => $this->whenLoaded('liability', fn (): ?array => $this->liability !== null ? [
                'id' => $this->liability->id,
                'liability_code' => $this->liability->liability_code,
                'name' => $this->liability->name,
            ] : null),
            'journal_entry_id' => $this->journal_entry_id,
            'journal_entry' => $this->whenLoaded('journalEntry', fn (): ?array => $this->journalEntry !== null ? [
                'id' => $this->journalEntry->id,
                'journal_number' => $this->journalEntry->journal_number,
                'journal_date' => $this->journalEntry->journal_date->format('Y-m-d'),
                'status' => $this->journalEntry->status->value,
                'derived_state' => $this->journalEntry->derivedState(),
                'is_reversed' => $this->journalEntry->isReversed(),
                'total_debit' => (string) $this->journalEntry->total_debit,
                'total_credit' => (string) $this->journalEntry->total_credit,
                'lines' => $this->journalEntry->relationLoaded('lines')
                    ? JournalEntryLineResource::collection($this->journalEntry->lines)->resolve()
                    : null,
            ] : null),
            'description' => $this->description,
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator', fn (): ?array => $this->creator !== null ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
