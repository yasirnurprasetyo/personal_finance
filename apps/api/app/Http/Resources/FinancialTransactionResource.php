<?php

namespace App\Http\Resources;

use App\Models\CashBankAccount;
use App\Models\FinancialTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FinancialTransaction
 */
class FinancialTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'transaction_number' => $this->transaction_number,
            'transaction_type' => $this->transaction_type->value,
            'transaction_type_label' => $this->transaction_type->label(),
            'transaction_date' => $this->transaction_date->format('Y-m-d'),
            'amount' => (string) $this->amount,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn (): ?array => $this->category !== null ? [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'type' => $this->category->type->value,
                'linked_coa_id' => $this->category->linked_coa_id,
            ] : null),
            'cash_bank_account_id' => $this->cash_bank_account_id,
            'cash_bank_account' => $this->whenLoaded('cashBankAccount', fn (): ?array => $this->formatCashBank($this->cashBankAccount)),
            'source_account_id' => $this->source_account_id,
            'source_account' => $this->whenLoaded('sourceAccount', fn (): ?array => $this->formatCashBank($this->sourceAccount)),
            'destination_account_id' => $this->destination_account_id,
            'destination_account' => $this->whenLoaded('destinationAccount', fn (): ?array => $this->formatCashBank($this->destinationAccount)),
            'payment_method_id' => $this->payment_method_id,
            'payment_method' => $this->whenLoaded('paymentMethod', fn (): ?array => $this->paymentMethod !== null ? [
                'id' => $this->paymentMethod->id,
                'name' => $this->paymentMethod->name,
                'method_type' => $this->paymentMethod->method_type->value,
            ] : null),
            'related_party_id' => $this->related_party_id,
            'related_party' => $this->whenLoaded('relatedParty', fn (): ?array => $this->relatedParty !== null ? [
                'id' => $this->relatedParty->id,
                'name' => $this->relatedParty->name,
                'party_type' => $this->relatedParty->party_type->value,
            ] : null),
            'journal_entry_id' => $this->journal_entry_id,
            'journal_entry' => $this->whenLoaded('journalEntry', function (): ?array {
                if ($this->journalEntry === null) {
                    return null;
                }

                $journal = $this->journalEntry;

                return [
                    'id' => $journal->id,
                    'journal_number' => $journal->journal_number,
                    'journal_date' => $journal->journal_date->format('Y-m-d'),
                    'description' => $journal->description,
                    'reference_number' => $journal->reference_number,
                    'status' => $journal->status->value,
                    'status_label' => $journal->status->label(),
                    'derived_state' => $journal->derivedState(),
                    'is_reversed' => $journal->isReversed(),
                    'is_reversal' => $journal->isReversal(),
                    'total_debit' => (string) $journal->total_debit,
                    'total_credit' => (string) $journal->total_credit,
                    'posted_at' => $journal->posted_at?->toIso8601String(),
                    'reversed_at' => $journal->reversed_at?->toIso8601String(),
                    'reversed_by' => $journal->reversed_by,
                    'reverser' => $journal->relationLoaded('reverser') && $journal->reverser !== null ? [
                        'id' => $journal->reverser->id,
                        'name' => $journal->reverser->name,
                    ] : null,
                    'reversal_journal_id' => $journal->relationLoaded('reversalJournal')
                        ? $journal->reversalJournal?->id
                        : null,
                    'reversal_journal' => $journal->relationLoaded('reversalJournal') && $journal->reversalJournal !== null ? [
                        'id' => $journal->reversalJournal->id,
                        'journal_number' => $journal->reversalJournal->journal_number,
                        'journal_date' => $journal->reversalJournal->journal_date->format('Y-m-d'),
                        'description' => $journal->reversalJournal->description,
                        'status' => $journal->reversalJournal->status->value,
                        'posted_at' => $journal->reversalJournal->posted_at?->toIso8601String(),
                    ] : null,
                    'reversal_reason' => ($journal->relationLoaded('reversalAuditEvent') || $journal->relationLoaded('reversalJournal'))
                        ? $journal->reversalReason()
                        : null,
                    'lines' => $journal->relationLoaded('lines')
                        ? JournalEntryLineResource::collection($journal->lines)->resolve()
                        : null,
                ];
            }),
            'description' => $this->description,
            'reference_number' => $this->reference_number,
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
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function formatCashBank(?CashBankAccount $account): ?array
    {
        if ($account === null) {
            return null;
        }

        return [
            'id' => $account->id,
            'name' => $account->name,
            'account_type' => $account->account_type->value,
            'institution_name' => $account->institution_name,
            'account_number' => $account->maskedAccountNumber(),
            'linked_coa_id' => $account->linked_coa_id,
        ];
    }
}
