<?php

namespace App\Http\Requests\SavingsGoal;

use App\Enums\SavingsGoalStatus;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\SavingsGoal;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListSavingsGoalsRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('viewAny', [SavingsGoal::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeNullableString('search');
        $this->normalizeUpperEnum('status');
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
            'status' => ['nullable', 'string', Rule::enum(SavingsGoalStatus::class)],
            'sort_by' => ['nullable', 'string', Rule::in([
                'created_at',
                'goal_number',
                'name',
                'start_date',
                'target_date',
                'target_amount',
            ])],
            'sort_direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
