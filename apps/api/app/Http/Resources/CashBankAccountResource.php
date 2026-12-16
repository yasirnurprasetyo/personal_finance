<?php

namespace App\Http\Resources;

use App\Models\CashBankAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CashBankAccount
 */
class CashBankAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'linked_coa_id' => $this->linked_coa_id,
            'linked_coa' => $this->whenLoaded('linkedCoa', fn (): ?array => $this->linkedCoa !== null ? [
                'id' => $this->linkedCoa->id,
                'code' => $this->linkedCoa->code,
                'name' => $this->linkedCoa->name,
                'account_type' => $this->linkedCoa->account_type->value,
                'normal_balance' => $this->linkedCoa->normal_balance->value,
                'is_active' => $this->linkedCoa->is_active,
            ] : null),
            'name' => $this->name,
            'account_type' => $this->account_type->value,
            'account_type_label' => $this->account_type->label(),
            'institution_name' => $this->institution_name,
            'account_number' => $this->maskedAccountNumber(),
            'has_account_number' => $this->account_number !== null && $this->account_number !== '',
            'description' => $this->description,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
