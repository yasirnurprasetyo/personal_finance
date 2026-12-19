<?php

namespace App\Http\Requests\Journal;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\JournalEntry;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class StoreJournalRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('create', [JournalEntry::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeTrimmedString('journal_date');
        $this->normalizeTrimmedString('description');
        $this->normalizeNullableString('reference_number');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'journal_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'min:1', 'max:1000'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*' => ['required', 'array'],
            'lines.*.account_id' => ['required', 'uuid'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.debit' => ['required'],
            'lines.*.credit' => ['required'],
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
            'journal_date.required' => 'Tanggal jurnal wajib diisi.',
            'journal_date.date_format' => 'Tanggal jurnal harus berformat YYYY-MM-DD.',
            'description.required' => 'Deskripsi jurnal wajib diisi.',
            'description.max' => 'Deskripsi jurnal maksimal 1000 karakter.',
            'reference_number.max' => 'Nomor referensi maksimal 100 karakter.',
            'lines.required' => 'Baris jurnal wajib diisi.',
            'lines.array' => 'Format baris jurnal tidak valid.',
            'lines.min' => 'Jurnal minimal harus memiliki 2 baris akun.',
            'lines.*.account_id.required' => 'Akun COA pada setiap baris wajib dipilih.',
            'lines.*.account_id.uuid' => 'Akun COA harus berupa UUID yang valid.',
            'lines.*.description.max' => 'Deskripsi baris maksimal 500 karakter.',
            'lines.*.debit.required' => 'Nilai debit wajib diisi (gunakan 0 jika mengisi kredit).',
            'lines.*.credit.required' => 'Nilai kredit wajib diisi (gunakan 0 jika mengisi debit).',
            'status.prohibited' => 'Status jurnal tidak dapat diatur secara manual oleh klien.',
            'journal_number.prohibited' => 'Nomor jurnal hanya ditetapkan saat proses posting.',
            'posted_by.prohibited' => 'Field posted_by tidak dapat diatur secara manual.',
            'posted_at.prohibited' => 'Field posted_at tidak dapat diatur secara manual.',
            'workspace_id.prohibited' => 'Workspace jurnal tidak dapat diubah melalui payload.',
            'created_by.prohibited' => 'Pembuat jurnal ditentukan otomatis dari pengguna terautentikasi.',
        ];
    }
}
