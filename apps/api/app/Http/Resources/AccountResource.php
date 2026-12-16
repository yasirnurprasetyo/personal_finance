<?php

namespace App\Http\Resources;

use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Account
 */
class AccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'code' => $this->code,
            'name' => $this->name,
            'account_type' => $this->account_type->value,
            'account_type_label' => $this->account_type->label(),
            'normal_balance' => $this->normal_balance->value,
            'normal_balance_label' => $this->normal_balance->label(),
            'parent_id' => $this->parent_id,
            'parent' => $this->whenLoaded('parent', fn (): ?array => $this->parent !== null ? [
                'id' => $this->parent->id,
                'code' => $this->parent->code,
                'name' => $this->parent->name,
                'account_type' => $this->parent->account_type->value,
                'normal_balance' => $this->parent->normal_balance->value,
            ] : null),
            'description' => $this->description,
            'is_active' => $this->is_active,
            'is_system' => $this->is_system,
            'children_count' => $this->whenCounted('children'),
            'children' => $this->whenLoaded('children', fn () => self::collection($this->children)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
