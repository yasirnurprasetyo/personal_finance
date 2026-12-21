<?php

namespace App\Http\Requests\Transaction;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\FinancialTransaction;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;

class StoreIncomeExpenseTransactionRequest extends FormRequest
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
        $this->normalizeNullableString('category_id');
        $this->normalizeNullableString('cash_bank_account_id');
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
            'category_id' => ['required', 'uuid'],
            'cash_bank_account_id' => ['required', 'uuid'],
            'payment_method_id' => ['required', 'uuid'],
            'related_party_id' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:1000'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'source_account_id' => ['prohibited'],
            'destination_account_id' => ['prohibited'],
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
            'category_id.required' => 'Kategori wajib dipilih.',
            'category_id.uuid' => 'Kategori harus berupa UUID yang valid.',
            'cash_bank_account_id.required' => 'Akun Kas & Bank wajib dipilih.',
            'cash_bank_account_id.uuid' => 'Akun Kas & Bank harus berupa UUID yang valid.',
            'payment_method_id.required' => 'Metode pembayaran wajib dipilih.',
            'payment_method_id.uuid' => 'Metode pembayaran harus berupa UUID yang valid.',
            'related_party_id.uuid' => 'Pihak terkait harus berupa UUID yang valid.',
            'description.max' => 'Deskripsi maksimal 1000 karakter.',
            'reference_number.max' => 'Nomor referensi maksimal 100 karakter.',
            'source_account_id.prohibited' => 'Field source_account_id tidak digunakan untuk transaksi ini.',
            'destination_account_id.prohibited' => 'Field destination_account_id tidak digunakan untuk transaksi ini.',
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
