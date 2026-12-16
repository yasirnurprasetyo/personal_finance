<?php

namespace App\Http\Resources;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'name' => $this->name,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'parent_id' => $this->parent_id,
            'parent' => $this->whenLoaded('parent', fn (): ?array => $this->parent !== null ? [
                'id' => $this->parent->id,
                'name' => $this->parent->name,
                'type' => $this->parent->type->value,
            ] : null),
            'linked_coa_id' => $this->linked_coa_id,
            'linked_coa' => $this->whenLoaded('linkedCoa', fn (): ?array => $this->linkedCoa !== null ? [
                'id' => $this->linkedCoa->id,
                'code' => $this->linkedCoa->code,
                'name' => $this->linkedCoa->name,
                'account_type' => $this->linkedCoa->account_type->value,
                'normal_balance' => $this->linkedCoa->normal_balance->value,
                'is_active' => $this->linkedCoa->is_active,
            ] : null),
            'description' => $this->description,
            'is_active' => $this->is_active,
            'children_count' => $this->whenCounted('children'),
            'children' => $this->whenLoaded('children', fn () => self::collection($this->children)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
