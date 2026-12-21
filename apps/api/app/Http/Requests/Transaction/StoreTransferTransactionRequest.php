<?php

namespace App\Http\Requests\Transaction;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\FinancialTransaction;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class StoreTransferTransactionRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('create', [FinancialTransaction::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeTrimmedString('transaction_date');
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
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required'],
            'source_account_id' => ['required', 'uuid'],
            'destination_account_id' => ['required', 'uuid'],
            'payment_method_id' => ['nullable', 'uuid'],
            'related_party_id' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:1000'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'category_id' => ['prohibited'],
            'cash_bank_account_id' => ['prohibited'],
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
            'amount.required' => 'Nominal transfer wajib diisi.',
            'source_account_id.required' => 'Akun sumber transfer wajib dipilih.',
            'source_account_id.uuid' => 'Akun sumber transfer harus berupa UUID yang valid.',
            'destination_account_id.required' => 'Akun tujuan transfer wajib dipilih.',
            'destination_account_id.uuid' => 'Akun tujuan transfer harus berupa UUID yang valid.',
            'payment_method_id.uuid' => 'Metode pembayaran harus berupa UUID yang valid.',
            'related_party_id.uuid' => 'Pihak terkait harus berupa UUID yang valid.',
            'description.max' => 'Deskripsi maksimal 1000 karakter.',
            'reference_number.max' => 'Nomor referensi maksimal 100 karakter.',
            'category_id.prohibited' => 'Transaksi transfer tidak boleh menggunakan kategori pemasukan atau pengeluaran.',
            'cash_bank_account_id.prohibited' => 'Gunakan source_account_id dan destination_account_id untuk transfer.',
            'transaction_type.prohibited' => 'Jenis transaksi ditentukan otomatis oleh endpoint.',
            'transaction_number.prohibited' => 'Nomor transaksi dihasilkan otomatis oleh sistem.',
            'journal_entry_id.prohibited' => 'Referensi jurnal dihasilkan otomatis saat posting.',
            'status.prohibited' => 'Status transaksi dikelola otomatis oleh sistem.',
            'posted_by.prohibited' => 'Field posted_by tidak dapat diatur manual.',
            'posted_at.prohibited' => 'Field posted_at tidak dapat diatur manual.',
            'workspace_id.prohibited' => 'Workspace transaksi tidak dapat diubah.',
            'created_by.prohibited' => 'Pembuat transaksi ditentukan otomatis dari pengguna terautentikasi.',
        ];
    }
}
