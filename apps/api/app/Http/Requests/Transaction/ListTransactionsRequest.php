<?php

namespace App\Http\Requests\Transaction;

use App\Enums\TransactionStatus;
use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\FinancialTransaction;
use App\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListTransactionsRequest extends FormRequest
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
        $this->normalizeUpperEnum('status');
        $this->normalizeNullableString('date_from');
        $this->normalizeNullableString('date_to');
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
            'status' => ['nullable', 'string', Rule::enum(TransactionStatus::class)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'sort_by' => ['nullable', 'string', Rule::in(['transaction_date', 'created_at', 'amount'])],
            'sort_direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.Illuminate\Validation\Rules\Enum' => 'Status transaksi harus DRAFT atau POSTED.',
            'date_from.date_format' => 'Tanggal awal harus berformat YYYY-MM-DD.',
            'date_to.date_format' => 'Tanggal akhir harus berformat YYYY-MM-DD.',
            'date_to.after_or_equal' => 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.',
            'sort_by.in' => 'Pengurutan hanya mendukung transaction_date, created_at, atau amount.',
            'sort_direction.in' => 'Arah pengurutan harus asc atau desc.',
            'per_page.integer' => 'Jumlah data per halaman harus berupa angka.',
            'per_page.min' => 'Jumlah data per halaman minimal 1.',
            'per_page.max' => 'Jumlah data per halaman maksimal 100.',
        ];
    }
}
