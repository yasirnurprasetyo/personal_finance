<?php

namespace App\Http\Requests\Asset;

use App\Enums\AssetStatus;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Asset;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListAssetsRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('viewAny', [Asset::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeNullableString('search');
        $this->normalizeUpperEnum('status');
        $this->normalizeNullableString('asset_category');
        $this->normalizeNullableString('asset_coa_id');
        $this->normalizeNullableString('sort_by');
        if ($this->has('sort_direction') && $this->input('sort_direction') !== null) {
            $dir = strtolower(trim((string) $this->input('sort_direction')));
            $this->merge(['sort_direction' => $dir === '' ? null : $dir]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', Rule::enum(AssetStatus::class)],
            'asset_category' => ['nullable', 'string', 'max:80'],
            'is_historical' => ['nullable', 'boolean'],
            'asset_coa_id' => ['nullable', 'uuid'],
            'sort_by' => ['nullable', 'string', Rule::in([
                'created_at',
                'asset_code',
                'name',
                'acquisition_date',
                'current_value',
                'carrying_amount',
            ])],
            'sort_direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
