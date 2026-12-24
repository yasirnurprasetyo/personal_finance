<?php

namespace App\Http\Requests\SavingsGoal;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\SavingsGoal;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class StoreSavingsGoalRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('create', [SavingsGoal::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeTrimmedString('name');
        $this->normalizeNullableString('description');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'target_amount' => ['required', 'numeric', 'gt:0'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'target_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'goal_number' => ['prohibited'],
            'status' => ['prohibited'],
            'workspace_id' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama target tabungan wajib diisi.',
            'target_amount.required' => 'Target nominal tabungan wajib diisi.',
            'target_amount.gt' => 'Target nominal tabungan harus lebih besar dari nol.',
            'start_date.required' => 'Tanggal mulai target tabungan wajib diisi.',
            'target_date.after_or_equal' => 'Tanggal target tidak boleh lebih kecil dari tanggal mulai.',
        ];
    }
}
