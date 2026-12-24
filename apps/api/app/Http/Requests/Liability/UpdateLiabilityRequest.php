<?php

namespace App\Http\Requests\Liability;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Liability;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class UpdateLiabilityRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');
        $liability = $this->route('liability');

        return $user !== null
            && $workspace instanceof Workspace
            && $liability instanceof Liability
            && $user->can('update', $liability);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeTrimmedString('liability_code');
        $this->normalizeTrimmedString('name');
        $this->normalizeTrimmedString('liability_type');
        $this->normalizeNullableString('creditor_name');
        $this->normalizeNullableString('description');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'liability_code' => ['sometimes', 'required', 'string', 'max:50'],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'liability_type' => ['sometimes', 'required', 'string', 'max:50'],
            'liability_coa_id' => ['sometimes', 'required', 'uuid'],
            'creditor_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'related_party_id' => ['sometimes', 'nullable', 'uuid'],
            'initial_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'interest_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'outstanding_amount' => ['prohibited'],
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
            'outstanding_amount.prohibited' => 'Sisa kewajiban tidak dapat diubah langsung; gunakan pembayaran atau peristiwa penyesuaian.',
            'status.prohibited' => 'Status kewajiban diperbarui otomatis berdasarkan peristiwa pembayaran/penyesuaian.',
        ];
    }
}
