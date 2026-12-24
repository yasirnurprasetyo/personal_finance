<?php

namespace App\Http\Requests\Asset;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Asset;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAssetRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');
        $asset = $this->route('asset');

        return $user !== null
            && $workspace instanceof Workspace
            && $asset instanceof Asset
            && $user->can('update', $asset);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeTrimmedString('asset_code');
        $this->normalizeTrimmedString('name');
        $this->normalizeTrimmedString('asset_category');
        $this->normalizeNullableString('description');
        $this->normalizeNullableString('acquisition_method');
        $this->normalizeNullableString('location');
        $this->normalizeNullableString('notes');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'asset_code' => ['sometimes', 'required', 'string', 'max:50'],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'asset_category' => ['sometimes', 'required', 'string', 'max:80'],
            'asset_coa_id' => ['sometimes', 'required', 'uuid'],
            'acquisition_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'acquisition_cost' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'current_value' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'acquisition_method' => ['sometimes', 'nullable', 'string', 'max:50'],
            'location' => ['sometimes', 'nullable', 'string', 'max:150'],
            'related_party_id' => ['sometimes', 'nullable', 'uuid'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'carrying_amount' => ['prohibited'],
            'opening_journal_entry_id' => ['prohibited'],
            'is_historical' => ['prohibited'],
            'status' => ['prohibited'],
            'workspace_id' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'carrying_amount.prohibited' => 'Nilai tercatat akuntansi tidak boleh diubah langsung tanpa peristiwa akuntansi.',
            'status.prohibited' => 'Gunakan endpoint pelepasan aset untuk mengubah status aset menjadi DISPOSED.',
        ];
    }
}
