<?php

namespace App\Services;

use App\Enums\JournalAuditEventType;
use App\Enums\JournalStatus;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\User;
use App\Models\Workspace;
use App\Support\HierarchyHelper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JournalEntryService
{
    public function __construct(
        private readonly JournalValidationService $validationService,
        private readonly JournalAuditService $auditService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, JournalEntry>
     */
    public function list(Workspace $workspace, array $filters): LengthAwarePaginator
    {
        $query = JournalEntry::query()
            ->forWorkspace($workspace)
            ->with(['creator', 'poster', 'reverser', 'reverses', 'reversalJournal'])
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
        return DB::transaction(fn (): JournalEntry => $this->createDraftWithinTransaction($workspace, $data, $actor));
    }

    /**
     * Buat draft jurnal di dalam transaksi database yang sudah aktif (tanpa nested transaction).
     *
     * @param  array<string, mixed>  $data
     */
    public function createDraftWithinTransaction(Workspace $workspace, array $data, User $actor): JournalEntry
    {
        /** @var array<int, array<string, mixed>> $rawLines */
        $rawLines = $data['lines'] ?? [];
        $prepared = $this->validationService->validateRawLines($workspace->id, $rawLines);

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

        $this->auditService->record(
            workspaceId: $workspace->id,
            journalId: $journal->id,
            eventType: JournalAuditEventType::JOURNAL_CREATED,
            actorId: $actor->id,
            metadata: [
                'journal_date' => $journal->journal_date->format('Y-m-d'),
                'description' => $journal->description,
                'reference_number' => $journal->reference_number,
                'total_debit' => (string) $journal->total_debit,
                'total_credit' => (string) $journal->total_credit,
                'line_count' => count($prepared['lines']),
            ],
        );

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

        return $journal->load(['lines.account', 'creator', 'poster', 'reverser', 'reverses', 'reversalJournal'])->loadCount('lines');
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
                $prepared = $this->validationService->validateRawLines($workspace->id, $rawLines);

                $locked->lines()->delete();
                $this->insertLines($locked, $prepared['lines']);

                $locked->total_debit = $prepared['total_debit'];
                $locked->total_credit = $prepared['total_credit'];
            }

            $locked->save();

            $this->auditService->record(
                workspaceId: $workspace->id,
                journalId: $locked->id,
                eventType: JournalAuditEventType::JOURNAL_UPDATED,
                actorId: $actor->id,
                metadata: [
                    'journal_date' => $locked->journal_date->format('Y-m-d'),
                    'description' => $locked->description,
                    'reference_number' => $locked->reference_number,
                    'total_debit' => (string) $locked->total_debit,
                    'total_credit' => (string) $locked->total_credit,
                ],
            );

            Log::info('journal.draft_updated', [
                'workspace_id' => $workspace->id,
                'journal_entry_id' => $locked->id,
                'total_debit' => $locked->total_debit,
                'total_credit' => $locked->total_credit,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);

            return $locked->load(['lines.account', 'creator', 'poster', 'reverser', 'reverses', 'reversalJournal'])->loadCount('lines');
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
            $journalDate = $locked->journal_date->format('Y-m-d');
            $description = $locked->description;
            $locked->delete();

            $this->auditService->record(
                workspaceId: $workspace->id,
                journalId: $journalId,
                eventType: JournalAuditEventType::JOURNAL_DELETED,
                actorId: $actor->id,
                metadata: [
                    'journal_date' => $journalDate,
                    'description' => $description,
                ],
            );

            Log::info('journal.draft_deleted', [
                'workspace_id' => $workspace->id,
                'journal_entry_id' => $journalId,
                'actor_user_id' => $actor->id,
                'occurred_at' => now()->toIso8601String(),
            ]);
        });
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
