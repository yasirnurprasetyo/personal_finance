<?php

namespace App\Http\Requests\Transaction;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTransactionRequest extends FormRequest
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
        $this->normalizeTrimmedString('transaction_date');
        $this->normalizeNullableString('category_id');
        $this->normalizeNullableString('cash_bank_account_id');
        $this->normalizeNullableString('source_account_id');
        $this->normalizeNullableString('destination_account_id');
        $this->normalizeNullableString('payment_method_id');
        $this->normalizeNullableString('related_party_id');
        $this->normalizeNullableString('description');
        $this->normalizeNullableString('reference_number');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'transaction_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'amount' => ['sometimes', 'required'],
            'category_id' => ['nullable', 'uuid'],
            'cash_bank_account_id' => ['nullable', 'uuid'],
            'source_account_id' => ['nullable', 'uuid'],
            'destination_account_id' => ['nullable', 'uuid'],
            'payment_method_id' => ['nullable', 'uuid'],
            'related_party_id' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:1000'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'transaction_type' => ['prohibited'],
            'transaction_number' => ['prohibited'],
            'journal_entry_id' => ['prohibited'],
            'status' => ['prohibited'],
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
            'transaction_date.required' => 'Tanggal transaksi wajib diisi.',
            'transaction_date.date_format' => 'Tanggal transaksi harus berformat YYYY-MM-DD.',
            'amount.required' => 'Nominal transaksi wajib diisi.',
            'category_id.uuid' => 'Kategori harus berupa UUID yang valid.',
            'cash_bank_account_id.uuid' => 'Akun Kas & Bank harus berupa UUID yang valid.',
            'source_account_id.uuid' => 'Akun sumber harus berupa UUID yang valid.',
            'destination_account_id.uuid' => 'Akun tujuan harus berupa UUID yang valid.',
            'payment_method_id.uuid' => 'Metode pembayaran harus berupa UUID yang valid.',
            'related_party_id.uuid' => 'Pihak terkait harus berupa UUID yang valid.',
            'description.max' => 'Deskripsi maksimal 1000 karakter.',
            'reference_number.max' => 'Nomor referensi maksimal 100 karakter.',
            'transaction_type.prohibited' => 'Jenis transaksi tidak dapat diubah.',
            'transaction_number.prohibited' => 'Nomor transaksi tidak dapat diubah.',
            'journal_entry_id.prohibited' => 'Referensi jurnal dikelola otomatis oleh sistem.',
            'status.prohibited' => 'Status transaksi dikelola otomatis oleh sistem.',
            'posted_by.prohibited' => 'Field posted_by tidak dapat diubah.',
            'posted_at.prohibited' => 'Field posted_at tidak dapat diubah.',
            'workspace_id.prohibited' => 'Workspace transaksi tidak dapat diubah.',
            'created_by.prohibited' => 'Pembuat transaksi tidak dapat diubah.',
        ];
    }
}
