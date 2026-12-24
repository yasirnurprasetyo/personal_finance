<?php

namespace App\Services;

use App\Enums\JournalAuditEventType;
use App\Enums\JournalStatus;
use App\Http\Resources\JournalEntryResource;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class JournalReversalService
{
    public const IDEMPOTENCY_ENDPOINT = 'journals.reverse';

    public function __construct(
        private readonly JournalPostingService $postingService,
        private readonly IdempotencyService $idempotencyService,
        private readonly JournalAuditService $auditService,
        private readonly AssetLiabilitySyncService $assetLiabilitySyncService,
        private readonly SavingsGoalService $savingsGoalService,
    ) {}

    /**
     * Balikkan jurnal POSTED secara atomik dengan membuat dan memposting jurnal pembalik terpisah,
     * memperbarui metadata pembalikan pada jurnal asal, serta mendukung Idempotency-Key.
     *
     * @return array{status: int, payload: array<string, mixed>, replayed: bool}
     */
    public function reverse(
        Workspace $workspace,
        JournalEntry $journal,
        User $actor,
        string $reversalDate,
        string $reason,
        ?string $idempotencyKey = null,
    ): array {
        if ($journal->workspace_id !== $workspace->id) {
            abort(404, 'Jurnal tidak ditemukan pada workspace ini.');
        }

        $fingerprint = [
            'workspace_id' => $workspace->id,
            'journal_id' => $journal->id,
            'reversal_date' => $reversalDate,
            'reason' => $reason,
        ];

        return $this->idempotencyService->execute(
            workspaceId: $workspace->id,
            userId: $actor->id,
            endpoint: self::IDEMPOTENCY_ENDPOINT,
            idempotencyKey: $idempotencyKey,
            requestFingerprint: $fingerprint,
            callback: function () use ($workspace, $journal, $actor, $reversalDate, $reason): array {
                $result = $this->performAtomicReversal(
                    workspace: $workspace,
                    journal: $journal,
                    actor: $actor,
                    reversalDate: $reversalDate,
                    reason: $reason,
                );

                return [
                    'status' => 201,
                    'resource_type' => JournalEntry::class,
                    'resource_id' => $result['reversal']->id,
                    'payload' => [
                        'message' => 'Jurnal pembalik berhasil dibuat dan diposting.',
                        'original_journal' => (new JournalEntryResource($result['original']))->resolve(),
                        'reversal_journal' => (new JournalEntryResource($result['reversal']))->resolve(),
                    ],
                ];
            },
        );
    }

    /**
     * @return array{original: JournalEntry, reversal: JournalEntry}
     */
    private function performAtomicReversal(
        Workspace $workspace,
        JournalEntry $journal,
        User $actor,
        string $reversalDate,
        string $reason,
    ): array {
        /** @var JournalEntry $original */
        $original = JournalEntry::query()
            ->where('id', $journal->id)
            ->where('workspace_id', $workspace->id)
            ->lockForUpdate()
            ->firstOrFail();

        if (! $original->isPosted()) {
            throw ValidationException::withMessages([
                'journal' => ['Hanya jurnal berstatus POSTED yang dapat dibalikkan.'],
            ]);
        }

        if ($original->isReversal()) {
            throw ValidationException::withMessages([
                'journal' => ['Jurnal pembalik tidak dapat dibalikkan lagi melalui endpoint pembalikan standar.'],
            ]);
        }

        if ($original->reversed_at !== null || $original->reversalJournal()->exists()) {
            throw ValidationException::withMessages([
                'journal' => ['Jurnal ini sudah pernah dibalikkan dan tidak dapat dibalikkan ulang.'],
            ]);
        }

        $originalLines = $original->lines()->orderBy('line_number')->get();
        if ($originalLines->count() < 2) {
            throw ValidationException::withMessages([
                'journal' => ['Jurnal asal tidak memiliki baris akun yang valid untuk dibalikkan.'],
            ]);
        }

        $originLabel = $original->journal_number ?? $original->id;

        $reversalDraft = JournalEntry::query()->create([
            'workspace_id' => $workspace->id,
            'journal_number' => null,
            'journal_date' => $reversalDate,
            'description' => "Pembalikan {$originLabel}: {$reason}",
            'reference_number' => $original->journal_number,
            'status' => JournalStatus::DRAFT,
            'total_debit' => (string) $original->total_credit,
            'total_credit' => (string) $original->total_debit,
            'created_by' => $actor->id,
            'posted_by' => null,
            'posted_at' => null,
            'reversal_of_id' => $original->id,
        ]);

        foreach ($originalLines as $line) {
            JournalEntryLine::query()->create([
                'journal_entry_id' => $reversalDraft->id,
                'account_id' => $line->account_id,
                'description' => $line->description !== null
                    ? "Pembalikan: {$line->description}"
                    : "Pembalikan baris #{$line->line_number} ({$originLabel})",
                'debit' => (string) $line->credit,
                'credit' => (string) $line->debit,
                'line_number' => $line->line_number,
            ]);
        }

        // Posting melalui mesin posting eksisting agar validasi akun, periode, penomoran,
        // status POSTED, dan event audit JOURNAL_POSTED berjalan seragam dan atomik.
        $postedReversal = $this->postingService->postWithinTransaction($workspace, $reversalDraft, $actor);

        $reversedAt = now();
        $original->reversed_at = $reversedAt;
        $original->reversed_by = $actor->id;
        $original->save();

        $this->assetLiabilitySyncService->syncAfterJournalReversal($original);
        $this->savingsGoalService->invalidateByReversedTransferJournal($original, $actor);

        $this->auditService->record(
            workspaceId: $workspace->id,
            journalId: $original->id,
            eventType: JournalAuditEventType::JOURNAL_REVERSED,
            actorId: $actor->id,
            metadata: [
                'original_journal_number' => $original->journal_number,
                'reversal_journal_id' => $postedReversal->id,
                'reversal_journal_number' => $postedReversal->journal_number,
                'reversal_date' => $reversalDate,
                'reason' => $reason,
            ],
            timestamp: $reversedAt,
        );

        Log::info('journal.reversed', [
            'workspace_id' => $workspace->id,
            'original_journal_id' => $original->id,
            'original_journal_number' => $original->journal_number,
            'reversal_journal_id' => $postedReversal->id,
            'reversal_journal_number' => $postedReversal->journal_number,
            'reversal_date' => $reversalDate,
            'actor_user_id' => $actor->id,
            'reversed_at' => $reversedAt->toIso8601String(),
        ]);

        $original->load(['lines.account', 'creator', 'poster', 'reverser', 'reverses', 'reversalJournal'])
            ->loadCount('lines');

        return [
            'original' => $original,
            'reversal' => $postedReversal,
        ];
    }
}
