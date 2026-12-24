<?php

namespace App\Http\Requests\Liability;

use App\Enums\LiabilityStatus;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Liability;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListLiabilitiesRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('viewAny', [Liability::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeNullableString('search');
        $this->normalizeUpperEnum('status');
        $this->normalizeNullableString('liability_type');
        $this->normalizeNullableString('liability_coa_id');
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
            'status' => ['nullable', 'string', Rule::enum(LiabilityStatus::class)],
            'liability_type' => ['nullable', 'string', 'max:50'],
            'is_historical' => ['nullable', 'boolean'],
            'liability_coa_id' => ['nullable', 'uuid'],
            'sort_by' => ['nullable', 'string', Rule::in([
                'created_at',
                'liability_code',
                'name',
                'start_date',
                'due_date',
                'initial_amount',
                'outstanding_amount',
            ])],
            'sort_direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
