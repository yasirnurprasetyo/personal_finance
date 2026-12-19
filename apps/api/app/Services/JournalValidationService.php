<?php

namespace App\Services;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Support\DecimalAmount;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JournalValidationService
{
    /**
     * Validasi baris mentah dari payload API (digunakan saat membuat/mengubah draft)
     * serta hitung total debit dan kredit menggunakan aritmatika desimal eksak.
     *
     * @param  array<int, array<string, mixed>>  $rawLines
     * @return array{
     *     lines: array<int, array{
     *         account_id: string,
     *         description: ?string,
     *         debit: string,
     *         credit: string,
     *         line_number: int
     *     }>,
     *     total_debit: string,
     *     total_credit: string
     * }
     */
    public function validateRawLines(string $workspaceId, array $rawLines): array
    {
        if (count($rawLines) < 2) {
            throw ValidationException::withMessages([
                'lines' => ['Jurnal minimal harus memiliki 2 baris akun.'],
            ]);
        }

        $errors = [];
        $accountIds = [];
        $normalizedLines = [];
        $totalDebit = '0.00';
        $totalCredit = '0.00';

        foreach (array_values($rawLines) as $index => $line) {
            $accountId = isset($line['account_id']) ? trim((string) $line['account_id']) : '';
            if ($accountId === '' || ! Str::isUuid($accountId)) {
                $errors["lines.{$index}.account_id"][] = 'Akun COA pada baris jurnal harus berupa UUID yang valid.';
            } else {
                $accountIds[] = $accountId;
            }

            $debit = DecimalAmount::parse($line['debit'] ?? null);
            if ($debit === null) {
                $errors["lines.{$index}.debit"][] = 'Nominal debit harus berupa angka non-negatif dengan maksimal 2 angka desimal.';
            }

            $credit = DecimalAmount::parse($line['credit'] ?? null);
            if ($credit === null) {
                $errors["lines.{$index}.credit"][] = 'Nominal kredit harus berupa angka non-negatif dengan maksimal 2 angka desimal.';
            }

            if ($debit !== null && $credit !== null) {
                $debitPositive = DecimalAmount::isPositive($debit);
                $creditPositive = DecimalAmount::isPositive($credit);

                if ($debitPositive && $creditPositive) {
                    $errors["lines.{$index}"][] = 'Setiap baris jurnal hanya boleh mengisi salah satu sisi: debit atau kredit.';
                } elseif (! $debitPositive && ! $creditPositive) {
                    $errors["lines.{$index}"][] = 'Setiap baris jurnal tidak boleh memiliki nilai debit dan kredit nol sekaligus.';
                } else {
                    $totalDebit = DecimalAmount::add($totalDebit, $debit);
                    $totalCredit = DecimalAmount::add($totalCredit, $credit);
                }
            }

            $lineDescription = null;
            if (isset($line['description']) && $line['description'] !== null) {
                $trimmedDesc = trim((string) $line['description']);
                $lineDescription = $trimmedDesc === '' ? null : $trimmedDesc;
            }

            $normalizedLines[] = [
                'account_id' => $accountId,
                'description' => $lineDescription,
                'debit' => $debit ?? '0.00',
                'credit' => $credit ?? '0.00',
                'line_number' => $index + 1,
            ];
        }

        if ($accountIds !== []) {
            $this->validateAccounts($workspaceId, $normalizedLines, $accountIds, $errors);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'lines' => $normalizedLines,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    /**
     * Validasi ketat sebelum posting:
     * - Minimal 2 baris.
     * - Seluruh akun ada, milik workspace jurnal, dan aktif.
     * - Setiap baris memiliki debit atau kredit yang valid (non-negatif, salah satu sisi > 0).
     * - Total debit > 0 dan total debit === total kredit secara eksak.
     *
     * @return array{total_debit: string, total_credit: string}
     */
    public function validateForPosting(JournalEntry $journal): array
    {
        /** @var Collection<int, JournalEntryLine> $lines */
        $lines = $journal->lines()->orderBy('line_number')->get();

        if ($lines->count() < 2) {
            throw ValidationException::withMessages([
                'lines' => ['Jurnal minimal harus memiliki 2 baris akun sebelum diposting.'],
            ]);
        }

        $errors = [];
        $accountIds = [];
        $linePayloads = [];
        $totalDebit = '0.00';
        $totalCredit = '0.00';

        foreach ($lines->values() as $index => $line) {
            $accountId = (string) $line->account_id;
            $accountIds[] = $accountId;

            $debit = DecimalAmount::parse((string) $line->debit);
            $credit = DecimalAmount::parse((string) $line->credit);

            if ($debit === null || $credit === null) {
                $errors["lines.{$index}"][] = 'Nominal debit dan kredit pada baris jurnal tidak valid.';
            } else {
                $debitPositive = DecimalAmount::isPositive($debit);
                $creditPositive = DecimalAmount::isPositive($credit);

                if ($debitPositive && $creditPositive) {
                    $errors["lines.{$index}"][] = 'Setiap baris jurnal hanya boleh mengisi salah satu sisi: debit atau kredit.';
                } elseif (! $debitPositive && ! $creditPositive) {
                    $errors["lines.{$index}"][] = 'Setiap baris jurnal tidak boleh memiliki nilai debit dan kredit nol sekaligus.';
                } else {
                    $totalDebit = DecimalAmount::add($totalDebit, $debit);
                    $totalCredit = DecimalAmount::add($totalCredit, $credit);
                }
            }

            $linePayloads[] = [
                'account_id' => $accountId,
            ];
        }

        $this->validateAccounts($journal->workspace_id, $linePayloads, $accountIds, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if (! DecimalAmount::isPositive($totalDebit)) {
            throw ValidationException::withMessages([
                'journal' => ['Total debit jurnal harus lebih besar dari nol sebelum diposting.'],
            ]);
        }

        if (! DecimalAmount::equals($totalDebit, $totalCredit)) {
            throw ValidationException::withMessages([
                'journal' => ["Jurnal belum seimbang (Total Debit: {$totalDebit}, Total Kredit: {$totalCredit}). Total debit dan kredit harus sama sebelum diposting."],
            ]);
        }

        return [
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }

    /**
     * @param  array<int, array{account_id: string}>  $lines
     * @param  array<int, string>  $accountIds
     * @param  array<string, array<int, string>>  $errors
     */
    private function validateAccounts(
        string $workspaceId,
        array $lines,
        array $accountIds,
        array &$errors,
    ): void {
        $uniqueAccountIds = array_values(array_unique($accountIds));
        /** @var Collection<string, Account> $accountsById */
        $accountsById = Account::query()
            ->where('workspace_id', $workspaceId)
            ->whereIn('id', $uniqueAccountIds)
            ->get()
            ->keyBy('id');

        foreach ($lines as $index => $line) {
            $accountId = $line['account_id'];
            if ($accountId === '' || ! Str::isUuid($accountId)) {
                continue;
            }

            /** @var Account|null $account */
            $account = $accountsById->get($accountId);
            if ($account === null) {
                $errors["lines.{$index}.account_id"][] = 'Akun COA tidak ditemukan pada workspace ini.';

                continue;
            }

            if (! $account->is_active) {
                $errors["lines.{$index}.account_id"][] = "Akun COA \"{$account->code} — {$account->name}\" berstatus nonaktif dan tidak dapat digunakan.";
            }
        }
    }
}
