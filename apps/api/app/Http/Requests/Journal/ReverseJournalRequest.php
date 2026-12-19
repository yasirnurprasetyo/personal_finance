<?php

namespace App\Http\Requests\Journal;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class ReverseJournalRequest extends FormRequest
{
    use NormalizesInput;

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
        $this->normalizeTrimmedString('reversal_date');
        $this->normalizeTrimmedString('reason');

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
            'reversal_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'idempotency_key' => ['sometimes', 'required', 'string', 'max:150'],
            'status' => ['prohibited'],
            'journal_number' => ['prohibited'],
            'posted_by' => ['prohibited'],
            'posted_at' => ['prohibited'],
            'reversal_of_id' => ['prohibited'],
            'reversed_by' => ['prohibited'],
            'reversed_at' => ['prohibited'],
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
            'reversal_date.required' => 'Tanggal pembalikan jurnal wajib diisi.',
            'reversal_date.date_format' => 'Tanggal pembalikan jurnal harus berformat YYYY-MM-DD.',
            'reason.required' => 'Alasan pembalikan jurnal wajib diisi.',
            'reason.min' => 'Alasan pembalikan jurnal minimal 3 karakter.',
            'reason.max' => 'Alasan pembalikan jurnal maksimal 500 karakter.',
            'idempotency_key.required' => 'Header Idempotency-Key tidak boleh kosong.',
            'idempotency_key.max' => 'Header Idempotency-Key maksimal 150 karakter.',
            'status.prohibited' => 'Status jurnal dikelola otomatis oleh sistem.',
            'journal_number.prohibited' => 'Nomor jurnal dihasilkan otomatis saat pembalikan.',
            'posted_by.prohibited' => 'Field posted_by ditetapkan otomatis oleh sistem.',
            'posted_at.prohibited' => 'Field posted_at ditetapkan otomatis oleh sistem.',
            'reversal_of_id.prohibited' => 'Referensi pembalikan ditetapkan otomatis oleh sistem.',
            'reversed_by.prohibited' => 'Field reversed_by ditetapkan otomatis oleh sistem.',
            'reversed_at.prohibited' => 'Field reversed_at ditetapkan otomatis oleh sistem.',
            'workspace_id.prohibited' => 'Workspace jurnal tidak dapat diubah.',
            'created_by.prohibited' => 'Pembuat jurnal ditetapkan otomatis dari pengguna terautentikasi.',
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
