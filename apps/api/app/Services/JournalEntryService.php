<?php

namespace App\Services;

use App\Enums\JournalStatus;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\User;
use App\Models\Workspace;
use App\Support\DecimalAmount;
use App\Support\HierarchyHelper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JournalEntryService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, JournalEntry>
     */
    public function list(Workspace $workspace, array $filters): LengthAwarePaginator
    {
        $query = JournalEntry::query()
            ->forWorkspace($workspace)
            ->with(['creator', 'poster'])
            ->withCount('lines');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.HierarchyHelper::escapeLike(Str::lower($search)).'%';
            $query->where(function ($subQuery) use ($like): void {
                $subQuery->whereRaw('LOWER(description) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(COALESCE(reference_number, '')) LIKE ?", [$like]);
            });
        }

        if (isset($filters['status']) && $filters['status'] !== null && $filters['status'] !== '') {
            $status = $filters['status'] instanceof JournalStatus
                ? $filters['status']
                : JournalStatus::from((string) $filters['status']);
            $query->where('status', $status->value);
        }

        if (isset($filters['date_from']) && is_string($filters['date_from']) && $filters['date_from'] !== '') {
            $query->whereDate('journal_date', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to']) && is_string($filters['date_to']) && $filters['date_to'] !== '') {
            $query->whereDate('journal_date', '<=', $filters['date_to']);
        }

        $sortBy = isset($filters['sort_by']) && in_array($filters['sort_by'], ['journal_date', 'created_at'], true)
            ? (string) $filters['sort_by']
            : 'journal_date';
        $sortDirection = isset($filters['sort_direction']) && strtolower((string) $filters['sort_direction']) === 'asc'
            ? 'asc'
            : 'desc';

        $query->orderBy($sortBy, $sortDirection);
        if ($sortBy !== 'created_at') {
            $query->orderBy('created_at', $sortDirection);
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;
        $perPage = max(1, min(100, $perPage));

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(Workspace $workspace, array $data, User $actor): JournalEntry
    {
        /** @var array<int, array<string, mixed>> $rawLines */
        $rawLines = $data['lines'] ?? [];

        return DB::transaction(function () use ($workspace, $data, $rawLines, $actor): JournalEntry {
            $prepared = $this->prepareAndValidateLines($workspace->id, $rawLines);

            $journal = JournalEntry::query()->create([
                'workspace_id' => $workspace->id,
                'journal_number' => null,
                'journal_date' => (string) $data['journal_date'],
                'description' => (string) $data['description'],
                'reference_number' => $data['reference_number'] ?? null,
                'status' => JournalStatus::DRAFT,
                'total_debit' => $prepared['total_debit'],
                'total_credit' => $prepared['total_credit'],
                'created_by' => $actor->id,
                'posted_by' => null,
                'posted_at' => null,
            ]);

            $this->insertLines($journal, $prepared['lines']);

            Log::info('journal.draft_created', [
                'workspace_id' => $workspace->id,
                'journal_entry_id' => $journal->id,
                'journal_date' => $journal->journal_date->format('Y-m-d'),
                'total_debit' => $journal->total_debit,
                'total_credit' => $journal->total_credit,
                'line_count' => count($prepared['lines']),
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $journal->load(['lines.account', 'creator', 'poster'])->loadCount('lines');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(
        Workspace $workspace,
        JournalEntry $journal,
        array $data,
        User $actor,
    ): JournalEntry {
        if ($journal->workspace_id !== $workspace->id) {
            abort(404, 'Jurnal tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $journal, $data, $actor): JournalEntry {
            /** @var JournalEntry $locked */
            $locked = JournalEntry::query()
                ->where('id', $journal->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'journal' => ['Jurnal yang sudah diposting tidak dapat diubah.'],
                ]);
            }

            if (array_key_exists('journal_date', $data)) {
                $locked->journal_date = (string) $data['journal_date'];
            }
            if (array_key_exists('description', $data)) {
                $locked->description = (string) $data['description'];
            }
            if (array_key_exists('reference_number', $data)) {
                $locked->reference_number = $data['reference_number'];
            }

            if (array_key_exists('lines', $data)) {
                /** @var array<int, array<string, mixed>> $rawLines */
                $rawLines = is_array($data['lines']) ? $data['lines'] : [];
                $prepared = $this->prepareAndValidateLines($workspace->id, $rawLines);

                $locked->lines()->delete();
                $this->insertLines($locked, $prepared['lines']);

                $locked->total_debit = $prepared['total_debit'];
                $locked->total_credit = $prepared['total_credit'];
            }

            $locked->save();

            Log::info('journal.draft_updated', [
                'workspace_id' => $workspace->id,
                'journal_entry_id' => $locked->id,
                'total_debit' => $locked->total_debit,
                'total_credit' => $locked->total_credit,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $locked->load(['lines.account', 'creator', 'poster'])->loadCount('lines');
        });
    }

    public function deleteDraft(Workspace $workspace, JournalEntry $journal, User $actor): void
    {
        if ($journal->workspace_id !== $workspace->id) {
            abort(404, 'Jurnal tidak ditemukan pada workspace ini.');
        }

        DB::transaction(function () use ($workspace, $journal, $actor): void {
            /** @var JournalEntry $locked */
            $locked = JournalEntry::query()
                ->where('id', $journal->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'journal' => ['Jurnal yang sudah diposting tidak dapat dihapus.'],
                ]);
            }

            $journalId = $locked->id;
            $locked->delete();

            Log::info('journal.draft_deleted', [
                'workspace_id' => $workspace->id,
                'journal_entry_id' => $journalId,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);
        });
    }

    /**
     * Validasi baris jurnal, verifikasi akun milik workspace dan aktif, serta hitung total debit & kredit.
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
    private function prepareAndValidateLines(string $workspaceId, array $rawLines): array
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
            $uniqueAccountIds = array_values(array_unique($accountIds));
            /** @var Collection<string, Account> $accountsById */
            $accountsById = Account::query()
                ->where('workspace_id', $workspaceId)
                ->whereIn('id', $uniqueAccountIds)
                ->get()
                ->keyBy('id');

            foreach ($normalizedLines as $index => $line) {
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
     * @param  array<int, array{
     *     account_id: string,
     *     description: ?string,
     *     debit: string,
     *     credit: string,
     *     line_number: int
     * }>  $lines
     */
    private function insertLines(JournalEntry $journal, array $lines): void
    {
        foreach ($lines as $line) {
            JournalEntryLine::query()->create([
                'journal_entry_id' => $journal->id,
                'account_id' => $line['account_id'],
                'description' => $line['description'],
                'debit' => $line['debit'],
                'credit' => $line['credit'],
                'line_number' => $line['line_number'],
            ]);
        }
    }
}
