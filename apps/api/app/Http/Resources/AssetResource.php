<?php

namespace App\Http\Resources;

use App\Models\Asset;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Asset
 */
class AssetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'asset_code' => $this->asset_code,
            'name' => $this->name,
            'asset_category' => $this->asset_category,
            'description' => $this->description,
            'acquisition_date' => $this->acquisition_date?->format('Y-m-d'),
            'acquisition_cost' => (string) $this->acquisition_cost,
            'current_value' => (string) $this->current_value,
            'carrying_amount' => (string) $this->carrying_amount,
            'asset_coa_id' => $this->asset_coa_id,
            'asset_coa' => $this->whenLoaded('assetCoa', fn (): ?array => $this->assetCoa !== null ? [
                'id' => $this->assetCoa->id,
                'code' => $this->assetCoa->code,
                'name' => $this->assetCoa->name,
                'account_type' => $this->assetCoa->account_type->value,
                'is_active' => $this->assetCoa->is_active,
            ] : null),
            'acquisition_method' => $this->acquisition_method,
            'registration_mode' => $this->registration_mode,
            'is_historical' => $this->is_historical,
            'opening_journal_entry_id' => $this->opening_journal_entry_id,
            'opening_journal' => $this->whenLoaded('openingJournal', fn (): ?array => $this->openingJournal !== null ? [
                'id' => $this->openingJournal->id,
                'journal_number' => $this->openingJournal->journal_number,
                'journal_date' => $this->openingJournal->journal_date->format('Y-m-d'),
                'status' => $this->openingJournal->status->value,
                'is_reversed' => $this->openingJournal->isReversed(),
            ] : null),
            'location' => $this->location,
            'related_party_id' => $this->related_party_id,
            'related_party' => $this->whenLoaded('relatedParty', fn (): ?array => $this->relatedParty !== null ? [
                'id' => $this->relatedParty->id,
                'name' => $this->relatedParty->name,
                'party_type' => $this->relatedParty->party_type->value,
            ] : null),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'disposed_at' => $this->disposed_at?->format('Y-m-d'),
            'disposal_notes' => $this->disposal_notes,
            'notes' => $this->notes,
            'events_count' => $this->whenCounted('events'),
            'events' => $this->whenLoaded('events', fn () => AssetEventResource::collection($this->events)),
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
