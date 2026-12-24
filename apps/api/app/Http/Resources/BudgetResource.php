<?php

namespace App\Http\Resources;

use App\Models\Budget;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Budget
 */
class BudgetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $totalPlanned = '0.00';
        if ($this->relationLoaded('items')) {
            foreach ($this->items as $item) {
                $totalPlanned = bcadd($totalPlanned, (string) $item->planned_amount, 2);
            }
        }

        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'budget_number' => $this->budget_number,
            'name' => $this->name,
            'description' => $this->description,
            'period_type' => $this->period_type->value,
            'period_type_label' => $this->period_type->label(),
            'start_date' => $this->start_date->format('Y-m-d'),
            'end_date' => $this->end_date->format('Y-m-d'),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'total_planned_amount' => $this->when($this->relationLoaded('items'), $totalPlanned),
            'items_count' => $this->whenCounted('items'),
            'items' => $this->whenLoaded('items', fn () => BudgetItemResource::collection($this->items)),
            'activated_at' => $this->activated_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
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
