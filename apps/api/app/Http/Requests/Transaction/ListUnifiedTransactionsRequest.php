<?php

namespace App\Http\Requests\Transaction;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\FinancialTransaction;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListUnifiedTransactionsRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user !== null
            && $workspace instanceof Workspace
            && $user->can('viewAny', [FinancialTransaction::class, $workspace]);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeNullableString('search');
        $this->normalizeUpperEnum('type');
        $this->normalizeUpperEnum('status');
        $this->normalizeNullableString('date_from');
        $this->normalizeNullableString('date_to');
        $this->normalizeNullableString('min_amount');
        $this->normalizeNullableString('max_amount');
        $this->normalizeNullableString('category_id');
        $this->normalizeNullableString('cash_bank_account_id');
        $this->normalizeNullableString('related_party_id');
        $this->normalizeNullableString('created_by');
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
            'type' => ['nullable', 'string', Rule::in(['INCOME', 'EXPENSE', 'TRANSFER', 'GENERAL_JOURNAL'])],
            'status' => ['nullable', 'string', Rule::in(['DRAFT', 'POSTED', 'REVERSED'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'min_amount' => ['nullable', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'min:0', 'gte:min_amount'],
            'category_id' => ['nullable', 'uuid'],
            'cash_bank_account_id' => ['nullable', 'uuid'],
            'related_party_id' => ['nullable', 'uuid'],
            'created_by' => ['nullable', 'uuid'],
            'sort_by' => ['nullable', 'string', Rule::in([
                'transaction_date',
                'created_at',
                'amount',
                'transaction_number',
                'transaction_type',
                'status',
            ])],
            'sort_direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.in' => 'Jenis transaksi harus INCOME, EXPENSE, TRANSFER, atau GENERAL_JOURNAL.',
            'status.in' => 'Status transaksi harus DRAFT, POSTED, atau REVERSED.',
            'date_from.date_format' => 'Tanggal mulai harus berformat YYYY-MM-DD.',
            'date_to.date_format' => 'Tanggal akhir harus berformat YYYY-MM-DD.',
            'date_to.after_or_equal' => 'Tanggal akhir tidak boleh lebih awal dari tanggal mulai.',
            'min_amount.numeric' => 'Jumlah minimum harus berupa angka yang valid.',
            'min_amount.min' => 'Jumlah minimum tidak boleh bernilai negatif.',
            'max_amount.numeric' => 'Jumlah maksimum harus berupa angka yang valid.',
            'max_amount.min' => 'Jumlah maksimum tidak boleh bernilai negatif.',
            'max_amount.gte' => 'Jumlah maksimum harus lebih besar atau sama dengan jumlah minimum.',
            'category_id.uuid' => 'ID kategori tidak valid.',
            'cash_bank_account_id.uuid' => 'ID akun Kas/Bank tidak valid.',
            'related_party_id.uuid' => 'ID pihak terkait tidak valid.',
            'created_by.uuid' => 'ID pembuat transaksi tidak valid.',
            'sort_by.in' => 'Kolom pengurutan tidak didukung.',
            'sort_direction.in' => 'Arah pengurutan harus asc atau desc.',
            'per_page.integer' => 'Jumlah data per halaman harus berupa angka.',
            'per_page.min' => 'Jumlah data per halaman minimal 1.',
            'per_page.max' => 'Jumlah data per halaman maksimal 100.',
        ];
    }
}
