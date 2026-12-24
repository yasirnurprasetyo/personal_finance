<?php

namespace App\Http\Requests\SavingsGoal;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\SavingsGoal;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSavingsGoalRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');
        $goal = $this->route('goal');

        return $user !== null
            && $workspace instanceof Workspace
            && $goal instanceof SavingsGoal
            && $user->can('update', $goal);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeTrimmedString('name');
        $this->normalizeNullableString('description');
        $this->normalizeUpperEnum('status');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'target_amount' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'start_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'target_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(['CANCELLED'])],
            'goal_number' => ['prohibited'],
            'workspace_id' => ['prohibited'],
        ];
    }
}
