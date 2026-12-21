<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\CategoryType;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\CashBankAccount;
use App\Models\Category;
use App\Models\PaymentMethod;
use App\Models\RelatedParty;
use App\Support\DecimalAmount;
use Illuminate\Validation\ValidationException;

class TransactionValidationService
{
    /**
     * Validasi aturan bisnis transaksi sesuai jenisnya (INCOME, EXPENSE, TRANSFER)
     * dan kembalikan pasangan COA debit/kredit beserta nominal tervalidasi.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{
     *     amount: string,
     *     debit_account_id: string,
     *     credit_account_id: string,
     *     debit_label: string,
     *     credit_label: string
     * }
     */
    public function validateAndResolveMapping(
        string $workspaceId,
        TransactionType $type,
        array $attributes,
    ): array {
        $errors = [];

        $amount = DecimalAmount::parse($attributes['amount'] ?? null);
        if ($amount === null || ! DecimalAmount::isPositive($amount)) {
            $errors['amount'][] = 'Nominal transaksi harus lebih besar dari nol dengan maksimal 2 angka desimal.';
        }

        $debitAccountId = '';
        $creditAccountId = '';
        $debitLabel = '';
        $creditLabel = '';

        if ($type === TransactionType::TRANSFER) {
            if (! empty($attributes['category_id'])) {
                $errors['category_id'][] = 'Transaksi transfer tidak boleh menggunakan kategori pemasukan atau pengeluaran.';
            }
            if (! empty($attributes['cash_bank_account_id'])) {
                $errors['cash_bank_account_id'][] = 'Transaksi transfer wajib menggunakan akun sumber dan akun tujuan terpisah.';
            }

            $sourceId = isset($attributes['source_account_id']) ? (string) $attributes['source_account_id'] : '';
            $destinationId = isset($attributes['destination_account_id']) ? (string) $attributes['destination_account_id'] : '';

            $sourceAccount = $this->resolveActiveCashBankAccount(
                workspaceId: $workspaceId,
                cashBankId: $sourceId,
                field: 'source_account_id',
                label: 'Akun sumber',
                errors: $errors,
            );

            $destinationAccount = $this->resolveActiveCashBankAccount(
                workspaceId: $workspaceId,
                cashBankId: $destinationId,
                field: 'destination_account_id',
                label: 'Akun tujuan',
                errors: $errors,
            );

            if ($sourceId !== '' && $destinationId !== '' && $sourceId === $destinationId) {
                $errors['destination_account_id'][] = 'Akun sumber dan akun tujuan transfer harus berbeda.';
            }

            $paymentMethodId = isset($attributes['payment_method_id']) ? (string) $attributes['payment_method_id'] : '';
            if ($paymentMethodId !== '') {
                $this->assertActivePaymentMethod($workspaceId, $paymentMethodId, $errors);
            }

            $relatedPartyId = isset($attributes['related_party_id']) ? (string) $attributes['related_party_id'] : '';
            if ($relatedPartyId !== '') {
                $this->assertWorkspaceRelatedParty($workspaceId, $relatedPartyId, $errors);
            }

            if ($sourceAccount !== null && $destinationAccount !== null) {
                $debitAccountId = $destinationAccount->linked_coa_id;
                $creditAccountId = $sourceAccount->linked_coa_id;
                $debitLabel = "Transfer masuk ke {$destinationAccount->name}";
                $creditLabel = "Transfer keluar dari {$sourceAccount->name}";
            }
        } else {
            if (! empty($attributes['source_account_id'])) {
                $errors['source_account_id'][] = 'Field source_account_id hanya berlaku untuk transaksi transfer.';
            }
            if (! empty($attributes['destination_account_id'])) {
                $errors['destination_account_id'][] = 'Field destination_account_id hanya berlaku untuk transaksi transfer.';
            }

            $expectedCategoryType = $type === TransactionType::INCOME
                ? CategoryType::INCOME
                : CategoryType::EXPENSE;
            $expectedCoaType = $type === TransactionType::INCOME
                ? AccountType::INCOME
                : AccountType::EXPENSE;

            $categoryId = isset($attributes['category_id']) ? (string) $attributes['category_id'] : '';
            $categoryCoa = $this->resolveActiveCategoryCoa(
                workspaceId: $workspaceId,
                categoryId: $categoryId,
                expectedCategoryType: $expectedCategoryType,
                expectedCoaType: $expectedCoaType,
                errors: $errors,
            );

            $cashBankId = isset($attributes['cash_bank_account_id']) ? (string) $attributes['cash_bank_account_id'] : '';
            $cashBankAccount = $this->resolveActiveCashBankAccount(
                workspaceId: $workspaceId,
                cashBankId: $cashBankId,
                field: 'cash_bank_account_id',
                label: 'Akun Kas & Bank',
                errors: $errors,
            );

            $paymentMethodId = isset($attributes['payment_method_id']) ? (string) $attributes['payment_method_id'] : '';
            if ($paymentMethodId === '') {
                $errors['payment_method_id'][] = 'Metode pembayaran wajib dipilih.';
            } else {
                $this->assertActivePaymentMethod($workspaceId, $paymentMethodId, $errors);
            }

            $relatedPartyId = isset($attributes['related_party_id']) ? (string) $attributes['related_party_id'] : '';
            if ($relatedPartyId !== '') {
                $this->assertWorkspaceRelatedParty($workspaceId, $relatedPartyId, $errors);
            }

            if ($categoryCoa !== null && $cashBankAccount !== null) {
                if ($type === TransactionType::INCOME) {
                    $debitAccountId = $cashBankAccount->linked_coa_id;
                    $creditAccountId = $categoryCoa['coa']->id;
                    $debitLabel = "Penerimaan ke {$cashBankAccount->name}";
                    $creditLabel = "Pendapatan kategori {$categoryCoa['category']->name}";
                } else {
                    $debitAccountId = $categoryCoa['coa']->id;
                    $creditAccountId = $cashBankAccount->linked_coa_id;
                    $debitLabel = "Beban kategori {$categoryCoa['category']->name}";
                    $creditLabel = "Pengeluaran dari {$cashBankAccount->name}";
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'amount' => $amount ?? '0.00',
            'debit_account_id' => $debitAccountId,
            'credit_account_id' => $creditAccountId,
            'debit_label' => $debitLabel,
            'credit_label' => $creditLabel,
        ];
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    private function resolveActiveCashBankAccount(
        string $workspaceId,
        string $cashBankId,
        string $field,
        string $label,
        array &$errors,
    ): ?CashBankAccount {
        if ($cashBankId === '') {
            $errors[$field][] = "{$label} wajib dipilih.";

            return null;
        }

        /** @var CashBankAccount|null $account */
        $account = CashBankAccount::query()
            ->with('linkedCoa')
            ->where('workspace_id', $workspaceId)
            ->where('id', $cashBankId)
            ->first();

        if ($account === null) {
            $errors[$field][] = "{$label} tidak ditemukan pada workspace ini.";

            return null;
        }

        if (! $account->is_active) {
            $errors[$field][] = "{$label} \"{$account->name}\" berstatus nonaktif.";

            return null;
        }

        $linkedCoa = $account->linkedCoa;
        if (
            $linkedCoa === null
            || $linkedCoa->workspace_id !== $workspaceId
            || $linkedCoa->account_type !== AccountType::ASSET
            || ! $linkedCoa->is_active
        ) {
            $errors[$field][] = "{$label} \"{$account->name}\" tidak memiliki akun COA bertipe ASSET yang aktif.";

            return null;
        }

        return $account;
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     * @return array{category: Category, coa: Account}|null
     */
    private function resolveActiveCategoryCoa(
        string $workspaceId,
        string $categoryId,
        CategoryType $expectedCategoryType,
        AccountType $expectedCoaType,
        array &$errors,
    ): ?array {
        if ($categoryId === '') {
            $errors['category_id'][] = 'Kategori wajib dipilih.';

            return null;
        }

        /** @var Category|null $category */
        $category = Category::query()
            ->with('linkedCoa')
            ->where('workspace_id', $workspaceId)
            ->where('id', $categoryId)
            ->first();

        if ($category === null) {
            $errors['category_id'][] = 'Kategori tidak ditemukan pada workspace ini.';

            return null;
        }

        if (! $category->is_active) {
            $errors['category_id'][] = "Kategori \"{$category->name}\" berstatus nonaktif.";

            return null;
        }

        if ($category->type !== $expectedCategoryType) {
            $errors['category_id'][] = "Kategori harus bertipe {$expectedCategoryType->value}.";

            return null;
        }

        $coa = $category->linkedCoa;
        if (
            $coa === null
            || $coa->workspace_id !== $workspaceId
            || $coa->account_type !== $expectedCoaType
            || ! $coa->is_active
        ) {
            $errors['category_id'][] = "Kategori \"{$category->name}\" belum memiliki akun COA {$expectedCoaType->value} yang aktif.";

            return null;
        }

        return [
            'category' => $category,
            'coa' => $coa,
        ];
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    private function assertActivePaymentMethod(
        string $workspaceId,
        string $paymentMethodId,
        array &$errors,
    ): void {
        /** @var PaymentMethod|null $method */
        $method = PaymentMethod::query()
            ->where('workspace_id', $workspaceId)
            ->where('id', $paymentMethodId)
            ->first();

        if ($method === null) {
            $errors['payment_method_id'][] = 'Metode pembayaran tidak ditemukan pada workspace ini.';

            return;
        }

        if (! $method->is_active) {
            $errors['payment_method_id'][] = "Metode pembayaran \"{$method->name}\" berstatus nonaktif.";
        }
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    private function assertWorkspaceRelatedParty(
        string $workspaceId,
        string $relatedPartyId,
        array &$errors,
    ): void {
        $exists = RelatedParty::query()
            ->where('workspace_id', $workspaceId)
            ->where('id', $relatedPartyId)
            ->exists();

        if (! $exists) {
            $errors['related_party_id'][] = 'Pihak terkait tidak ditemukan pada workspace ini.';
        }
    }
}
