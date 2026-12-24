<?php

namespace App\Http\Resources;

use App\Models\SavingsGoalContribution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SavingsGoalContribution
 */
class SavingsGoalContributionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'savings_goal_id' => $this->savings_goal_id,
            'contribution_date' => $this->contribution_date->format('Y-m-d'),
            'amount' => (string) $this->amount,
            'description' => $this->description,
            'transfer_transaction_id' => $this->transfer_transaction_id,
            'transfer_transaction' => $this->whenLoaded('transferTransaction', fn (): ?array => $this->transferTransaction !== null ? [
                'id' => $this->transferTransaction->id,
                'transaction_number' => $this->transferTransaction->transaction_number,
                'transaction_date' => $this->transferTransaction->transaction_date->format('Y-m-d'),
                'amount' => (string) $this->transferTransaction->amount,
                'status' => $this->transferTransaction->status->value,
            ] : null),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'invalidated_at' => $this->invalidated_at?->toIso8601String(),
            'invalidation_reason' => $this->invalidation_reason,
            'cancelled_by' => $this->cancelled_by,
            'canceller' => $this->whenLoaded('canceller', fn (): ?array => $this->canceller !== null ? [
                'id' => $this->canceller->id,
                'name' => $this->canceller->name,
            ] : null),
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
