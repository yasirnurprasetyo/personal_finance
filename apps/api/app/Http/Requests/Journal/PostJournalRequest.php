<?php

namespace App\Http\Requests\Journal;

use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class PostJournalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('manageFinancialRecords', $workspace);
    }

    protected function prepareForValidation(): void
    {
        if ($this->headers->has('Idempotency-Key')) {
            $this->merge([
                'idempotency_key' => trim((string) $this->header('Idempotency-Key')),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['sometimes', 'required', 'string', 'max:150'],
            'status' => ['prohibited'],
            'journal_number' => ['prohibited'],
            'posted_by' => ['prohibited'],
            'posted_at' => ['prohibited'],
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
            'idempotency_key.required' => 'Header Idempotency-Key tidak boleh kosong.',
            'idempotency_key.max' => 'Header Idempotency-Key maksimal 150 karakter.',
            'status.prohibited' => 'Status jurnal dikelola otomatis oleh mesin posting.',
            'journal_number.prohibited' => 'Nomor jurnal dihasilkan otomatis saat posting.',
            'posted_by.prohibited' => 'Field posted_by ditetapkan otomatis oleh sistem.',
            'posted_at.prohibited' => 'Field posted_at ditetapkan otomatis oleh sistem.',
            'workspace_id.prohibited' => 'Workspace jurnal tidak dapat diubah.',
            'created_by.prohibited' => 'Pembuat jurnal tidak dapat diubah.',
        ];
    }

    public function idempotencyKey(): ?string
    {
        if (! $this->headers->has('Idempotency-Key')) {
            return null;
        }

        $value = (string) $this->validated('idempotency_key');

        return $value === '' ? null : $value;
    }
}
