<?php

namespace App\Services;

use App\Models\CashBankAccount;
use App\Models\FinancialTransaction;
use App\Models\JournalEntry;
use App\Models\Workspace;
use App\Support\DecimalAmount;
use App\Support\HierarchyHelper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UnifiedTransactionService
{
    public const SOURCE_FINANCIAL_TRANSACTION = 'FINANCIAL_TRANSACTION';

    public const SOURCE_GENERAL_JOURNAL = 'GENERAL_JOURNAL';

    /**
     * Ambil daftar terpadu seluruh transaksi (Pemasukan, Pengeluaran, Transfer, dan Jurnal Umum standalone)
     * tanpa menduplikasi jurnal yang sudah dihasilkan oleh financial_transactions.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function list(Workspace $workspace, array $filters): LengthAwarePaginator
    {
        $driver = DB::connection()->getDriverName();
        $isPgsql = $driver === 'pgsql';

        $nullUuid = $isPgsql ? 'NULL::uuid' : 'NULL';
        $nullText = $isPgsql ? 'NULL::varchar' : 'NULL';
        $ftSourceExpr = $isPgsql ? "'FINANCIAL_TRANSACTION'::varchar" : "'FINANCIAL_TRANSACTION'";
        $jeSourceExpr = $isPgsql ? "'GENERAL_JOURNAL'::varchar" : "'GENERAL_JOURNAL'";
        $jeTypeExpr = $isPgsql ? "'GENERAL_JOURNAL'::varchar" : "'GENERAL_JOURNAL'";

        $ftQuery = DB::table('financial_transactions as ft')
            ->leftJoin('journal_entries as je', 'je.id', '=', 'ft.journal_entry_id')
            ->leftJoin('related_parties as rp', 'rp.id', '=', 'ft.related_party_id')
            ->where('ft.workspace_id', $workspace->id)
            ->selectRaw("
                ft.id AS item_id,
                {$ftSourceExpr} AS record_source,
                ft.transaction_number AS transaction_number,
                ft.transaction_date AS transaction_date,
                ft.transaction_type AS transaction_type,
                ft.description AS description,
                ft.reference_number AS reference_number,
                ft.amount AS amount,
                ft.status AS status,
                CASE WHEN je.reversed_at IS NOT NULL THEN 1 ELSE 0 END AS is_reversed,
                ft.category_id AS category_id,
                ft.cash_bank_account_id AS cash_bank_account_id,
                ft.source_account_id AS source_account_id,
                ft.destination_account_id AS destination_account_id,
                ft.related_party_id AS related_party_id,
                rp.name AS related_party_name,
                ft.created_by AS created_by,
                ft.created_at AS created_at
            ");

        $jeQuery = DB::table('journal_entries as j')
            ->where('j.workspace_id', $workspace->id)
            ->whereNotExists(function (QueryBuilder $sub) use ($workspace): void {
                $sub->selectRaw('1')
                    ->from('financial_transactions as ft2')
                    ->whereColumn('ft2.journal_entry_id', 'j.id')
                    ->where('ft2.workspace_id', $workspace->id);
            })
            ->selectRaw("
                j.id AS item_id,
                {$jeSourceExpr} AS record_source,
                j.journal_number AS transaction_number,
                j.journal_date AS transaction_date,
                {$jeTypeExpr} AS transaction_type,
                j.description AS description,
                j.reference_number AS reference_number,
                j.total_debit AS amount,
                j.status AS status,
                CASE WHEN j.reversed_at IS NOT NULL THEN 1 ELSE 0 END AS is_reversed,
                {$nullUuid} AS category_id,
                {$nullUuid} AS cash_bank_account_id,
                {$nullUuid} AS source_account_id,
                {$nullUuid} AS destination_account_id,
                {$nullUuid} AS related_party_id,
                {$nullText} AS related_party_name,
                j.created_by AS created_by,
                j.created_at AS created_at
            ");

        $unionQuery = $ftQuery->unionAll($jeQuery);
        $outer = DB::query()->fromSub($unionQuery, 'ut');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.HierarchyHelper::escapeLike(Str::lower($search)).'%';
            $outer->where(function (QueryBuilder $sub) use ($like): void {
                $sub->whereRaw("LOWER(COALESCE(transaction_number, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(description, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(reference_number, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(related_party_name, '')) LIKE ?", [$like]);
            });
        }

        if (isset($filters['type']) && is_string($filters['type']) && $filters['type'] !== '') {
            $outer->where('transaction_type', $filters['type']);
        }

        if (isset($filters['status']) && is_string($filters['status']) && $filters['status'] !== '') {
            match ($filters['status']) {
                'DRAFT' => $outer->where('status', 'DRAFT'),
                'POSTED' => $outer->where('status', 'POSTED')->where('is_reversed', 0),
                'REVERSED' => $outer->where('status', 'POSTED')->where('is_reversed', 1),
                default => null,
            };
        }

        if (isset($filters['date_from']) && is_string($filters['date_from']) && $filters['date_from'] !== '') {
            $outer->whereDate('transaction_date', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to']) && is_string($filters['date_to']) && $filters['date_to'] !== '') {
            $outer->whereDate('transaction_date', '<=', $filters['date_to']);
        }

        $minAmount = isset($filters['min_amount']) ? DecimalAmount::parse($filters['min_amount']) : null;
        if ($minAmount !== null) {
            if ($isPgsql) {
                $outer->whereRaw('amount >= CAST(? AS NUMERIC(20,2))', [$minAmount]);
            } else {
                $outer->whereRaw('CAST(amount AS NUMERIC) >= CAST(? AS NUMERIC)', [$minAmount]);
            }
        }

        $maxAmount = isset($filters['max_amount']) ? DecimalAmount::parse($filters['max_amount']) : null;
        if ($maxAmount !== null) {
            if ($isPgsql) {
                $outer->whereRaw('amount <= CAST(? AS NUMERIC(20,2))', [$maxAmount]);
            } else {
                $outer->whereRaw('CAST(amount AS NUMERIC) <= CAST(? AS NUMERIC)', [$maxAmount]);
            }
        }

        if (isset($filters['category_id']) && is_string($filters['category_id']) && $filters['category_id'] !== '') {
            $outer->where('category_id', $filters['category_id']);
        }

        if (isset($filters['cash_bank_account_id']) && is_string($filters['cash_bank_account_id']) && $filters['cash_bank_account_id'] !== '') {
            $cbId = $filters['cash_bank_account_id'];
            $outer->where(function (QueryBuilder $sub) use ($cbId): void {
                $sub->where('cash_bank_account_id', $cbId)
                    ->orWhere('source_account_id', $cbId)
                    ->orWhere('destination_account_id', $cbId);
            });
        }

        if (isset($filters['related_party_id']) && is_string($filters['related_party_id']) && $filters['related_party_id'] !== '') {
            $outer->where('related_party_id', $filters['related_party_id']);
        }

        if (isset($filters['created_by']) && is_string($filters['created_by']) && $filters['created_by'] !== '') {
            $outer->where('created_by', $filters['created_by']);
        }

        $sortBy = isset($filters['sort_by']) && is_string($filters['sort_by'])
            ? $filters['sort_by']
            : 'transaction_date';

        $sortDirection = isset($filters['sort_direction']) && strtolower((string) $filters['sort_direction']) === 'asc'
            ? 'asc'
            : 'desc';

        match ($sortBy) {
            'transaction_number' => $outer->orderBy('transaction_number', $sortDirection),
            'transaction_type' => $outer->orderBy('transaction_type', $sortDirection),
            'status' => $outer->orderBy('status', $sortDirection)->orderBy('is_reversed', $sortDirection),
            'amount' => $isPgsql
                ? $outer->orderBy('amount', $sortDirection)
                : $outer->orderByRaw("CAST(amount AS NUMERIC) {$sortDirection}"),
            'created_at' => $outer->orderBy('created_at', $sortDirection),
            default => $outer->orderBy('transaction_date', $sortDirection),
        };

        if ($sortBy !== 'created_at') {
            $outer->orderBy('created_at', $sortDirection);
        }
        $outer->orderBy('item_id', $sortDirection);

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 15;
        $perPage = max(1, min(100, $perPage));

        /** @var LengthAwarePaginator<int, object> $paginator */
        $paginator = $outer->paginate($perPage);

        $rows = collect($paginator->items());
        $hydrated = $this->hydrateUnifiedRows($workspace, $rows);

        /** @var LengthAwarePaginator<int, array<string, mixed>> $typedPaginator */
        $typedPaginator = $paginator;
        $typedPaginator->setCollection($hydrated);

        return $typedPaginator;
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function hydrateUnifiedRows(Workspace $workspace, Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $ftIds = $rows
            ->where('record_source', self::SOURCE_FINANCIAL_TRANSACTION)
            ->pluck('item_id')
            ->values()
            ->all();

        $jeIds = $rows
            ->where('record_source', self::SOURCE_GENERAL_JOURNAL)
            ->pluck('item_id')
            ->values()
            ->all();

        $financialTransactions = $ftIds !== []
            ? FinancialTransaction::query()
                ->forWorkspace($workspace)
                ->whereIn('id', $ftIds)
                ->with([
                    'category',
                    'cashBankAccount',
                    'sourceAccount',
                    'destinationAccount',
                    'paymentMethod',
                    'relatedParty',
                    'journalEntry.reversalJournal',
                    'journalEntry.reverser',
                    'creator',
                    'poster',
                ])
                ->get()
                ->keyBy('id')
            : collect();

        $generalJournals = $jeIds !== []
            ? JournalEntry::query()
                ->forWorkspace($workspace)
                ->whereIn('id', $jeIds)
                ->with([
                    'creator',
                    'poster',
                    'reverser',
                    'reverses',
                    'reversalJournal',
                ])
                ->get()
                ->keyBy('id')
            : collect();

        $journalAccountSummaries = $jeIds !== []
            ? $this->buildJournalAccountSummaries($jeIds)
            : [];

        return $rows
            ->map(function (object $row) use ($financialTransactions, $generalJournals, $journalAccountSummaries): ?array {
                $itemId = (string) $row->item_id;

                if ($row->record_source === self::SOURCE_FINANCIAL_TRANSACTION) {
                    /** @var FinancialTransaction|null $trx */
                    $trx = $financialTransactions->get($itemId);

                    return $trx !== null ? $this->mapFinancialTransaction($trx) : null;
                }

                /** @var JournalEntry|null $journal */
                $journal = $generalJournals->get($itemId);

                return $journal !== null
                    ? $this->mapGeneralJournal($journal, $journalAccountSummaries[$itemId] ?? null)
                    : null;
            })
            ->filter()
            ->values();
    }

    /**
     * Ambil ringkasan akun COA per jurnal dalam satu query ringkas tanpa memuat seluruh detail baris jurnal.
     *
     * @param  array<int, string>  $journalIds
     * @return array<string, string>
     */
    private function buildJournalAccountSummaries(array $journalIds): array
    {
        $rows = DB::table('journal_entry_lines as jel')
            ->join('accounts as a', 'a.id', '=', 'jel.account_id')
            ->whereIn('jel.journal_entry_id', $journalIds)
            ->orderBy('jel.line_number')
            ->get(['jel.journal_entry_id', 'a.code', 'a.name']);

        $grouped = [];
        foreach ($rows as $row) {
            $journalId = (string) $row->journal_entry_id;
            $label = trim("{$row->code} {$row->name}");
            $grouped[$journalId] ??= [];
            if (! in_array($label, $grouped[$journalId], true)) {
                $grouped[$journalId][] = $label;
            }
        }

        $summaries = [];
        foreach ($grouped as $journalId => $labels) {
            $total = count($labels);
            $head = array_slice($labels, 0, 2);
            $summary = implode(' · ', $head);
            if ($total > 2) {
                $summary .= ' (+'.($total - 2).' akun)';
            }
            $summaries[$journalId] = $summary;
        }

        return $summaries;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapFinancialTransaction(FinancialTransaction $trx): array
    {
        $journal = $trx->journalEntry;
        $isReversed = $journal !== null && $journal->isReversed();

        $accountSummary = match ($trx->transaction_type->value) {
            'TRANSFER' => trim(($trx->sourceAccount?->name ?? '-').' -> '.($trx->destinationAccount?->name ?? '-')),
            default => $trx->cashBankAccount?->name ?? '-',
        };

        return [
            'id' => $trx->id,
            'workspace_id' => $trx->workspace_id,
            'record_source' => self::SOURCE_FINANCIAL_TRANSACTION,
            'transaction_number' => $trx->transaction_number,
            'transaction_type' => $trx->transaction_type->value,
            'transaction_type_label' => $trx->transaction_type->label(),
            'transaction_date' => $trx->transaction_date->format('Y-m-d'),
            'description' => $trx->description,
            'reference_number' => $trx->reference_number,
            'amount' => (string) $trx->amount,
            'status' => $trx->status->value,
            'status_label' => $trx->status->label(),
            'derived_state' => $isReversed ? 'DIBALIKKAN' : null,
            'is_reversed' => $isReversed,
            'is_reversal' => false,
            'category_id' => $trx->category_id,
            'category' => $trx->category !== null ? [
                'id' => $trx->category->id,
                'name' => $trx->category->name,
                'type' => $trx->category->type->value,
                'linked_coa_id' => $trx->category->linked_coa_id,
            ] : null,
            'account_summary' => $accountSummary,
            'cash_bank_account_id' => $trx->cash_bank_account_id,
            'cash_bank_account' => $this->formatCashBank($trx->cashBankAccount),
            'source_account_id' => $trx->source_account_id,
            'source_account' => $this->formatCashBank($trx->sourceAccount),
            'destination_account_id' => $trx->destination_account_id,
            'destination_account' => $this->formatCashBank($trx->destinationAccount),
            'payment_method_id' => $trx->payment_method_id,
            'payment_method' => $trx->paymentMethod !== null ? [
                'id' => $trx->paymentMethod->id,
                'name' => $trx->paymentMethod->name,
                'method_type' => $trx->paymentMethod->method_type->value,
            ] : null,
            'related_party_id' => $trx->related_party_id,
            'related_party' => $trx->relatedParty !== null ? [
                'id' => $trx->relatedParty->id,
                'name' => $trx->relatedParty->name,
                'party_type' => $trx->relatedParty->party_type->value,
            ] : null,
            'journal_entry_id' => $trx->journal_entry_id,
            'journal_entry' => $journal !== null ? [
                'id' => $journal->id,
                'journal_number' => $journal->journal_number,
                'journal_date' => $journal->journal_date->format('Y-m-d'),
                'status' => $journal->status->value,
                'derived_state' => $journal->derivedState(),
                'is_reversed' => $journal->isReversed(),
                'reversal_of_id' => $journal->reversal_of_id,
                'reversal_journal_id' => $journal->reversalJournal?->id,
            ] : null,
            'created_by' => $trx->created_by,
            'creator' => $trx->creator !== null ? [
                'id' => $trx->creator->id,
                'name' => $trx->creator->name,
            ] : null,
            'posted_by' => $trx->posted_by,
            'poster' => $trx->poster !== null ? [
                'id' => $trx->poster->id,
                'name' => $trx->poster->name,
            ] : null,
            'posted_at' => $trx->posted_at?->toIso8601String(),
            'created_at' => $trx->created_at?->toIso8601String(),
            'updated_at' => $trx->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapGeneralJournal(JournalEntry $journal, ?string $accountSummary): array
    {
        $isReversed = $journal->isReversed();

        return [
            'id' => $journal->id,
            'workspace_id' => $journal->workspace_id,
            'record_source' => self::SOURCE_GENERAL_JOURNAL,
            'transaction_number' => $journal->journal_number,
            'transaction_type' => self::SOURCE_GENERAL_JOURNAL,
            'transaction_type_label' => 'Jurnal Umum',
            'transaction_date' => $journal->journal_date->format('Y-m-d'),
            'description' => $journal->description,
            'reference_number' => $journal->reference_number,
            'amount' => (string) $journal->total_debit,
            'status' => $journal->status->value,
            'status_label' => $journal->status->label(),
            'derived_state' => $journal->derivedState(),
            'is_reversed' => $isReversed,
            'is_reversal' => $journal->isReversal(),
            'category_id' => null,
            'category' => null,
            'account_summary' => $accountSummary ?? '-',
            'cash_bank_account_id' => null,
            'cash_bank_account' => null,
            'source_account_id' => null,
            'source_account' => null,
            'destination_account_id' => null,
            'destination_account' => null,
            'payment_method_id' => null,
            'payment_method' => null,
            'related_party_id' => null,
            'related_party' => null,
            'journal_entry_id' => $journal->id,
            'journal_entry' => [
                'id' => $journal->id,
                'journal_number' => $journal->journal_number,
                'journal_date' => $journal->journal_date->format('Y-m-d'),
                'status' => $journal->status->value,
                'derived_state' => $journal->derivedState(),
                'is_reversed' => $isReversed,
                'reversal_of_id' => $journal->reversal_of_id,
                'reversal_journal_id' => $journal->reversalJournal?->id,
            ],
            'created_by' => $journal->created_by,
            'creator' => $journal->creator !== null ? [
                'id' => $journal->creator->id,
                'name' => $journal->creator->name,
            ] : null,
            'posted_by' => $journal->posted_by,
            'poster' => $journal->poster !== null ? [
                'id' => $journal->poster->id,
                'name' => $journal->poster->name,
            ] : null,
            'posted_at' => $journal->posted_at?->toIso8601String(),
            'created_at' => $journal->created_at?->toIso8601String(),
            'updated_at' => $journal->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function formatCashBank(?CashBankAccount $account): ?array
    {
        if ($account === null) {
            return null;
        }

        return [
            'id' => $account->id,
            'name' => $account->name,
            'account_type' => $account->account_type->value,
            'institution_name' => $account->institution_name,
            'account_number' => $account->maskedAccountNumber(),
            'linked_coa_id' => $account->linked_coa_id,
        ];
    }
}
