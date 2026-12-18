<?php

namespace App\Http\Resources;

use App\Models\JournalEntryLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JournalEntryLine
 */
class JournalEntryLineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'journal_entry_id' => $this->journal_entry_id,
            'account_id' => $this->account_id,
            'account' => $this->whenLoaded('account', fn (): ?array => $this->account !== null ? [
                'id' => $this->account->id,
                'code' => $this->account->code,
                'name' => $this->account->name,
                'account_type' => $this->account->account_type->value,
                'normal_balance' => $this->account->normal_balance->value,
                'is_active' => $this->account->is_active,
            ] : null),
            'description' => $this->description,
            'debit' => (string) $this->debit,
            'credit' => (string) $this->credit,
            'line_number' => $this->line_number,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
