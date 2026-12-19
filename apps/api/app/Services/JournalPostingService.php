<?php

namespace App\Services;

use App\Contracts\AccountingPeriodGuard;
use App\Enums\JournalAuditEventType;
use App\Enums\JournalStatus;
use App\Http\Resources\JournalEntryResource;
use App\Models\JournalEntry;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class JournalPostingService
{
    public const IDEMPOTENCY_ENDPOINT = 'journals.post';

    public function __construct(
        private readonly JournalValidationService $validationService,
        private readonly JournalNumberGenerator $numberGenerator,
        private readonly AccountingPeriodGuard $periodGuard,
        private readonly IdempotencyService $idempotencyService,
        private readonly JournalAuditService $auditService,
    ) {}

    /**
     * Posting jurnal secara atomik dengan penguncian baris, validasi keseimbangan eksak,
     * pembuatan nomor jurnal unik per workspace & tahun, serta dukungan Idempotency-Key.
     *
     * @param  array<string, mixed>  $requestPayload
     * @return array{status: int, payload: array<string, mixed>, replayed: bool}
     */
    public function post(
        Workspace $workspace,
        JournalEntry $journal,
        User $actor,
        ?string $idempotencyKey = null,
        array $requestPayload = [],
    ): array {
        if ($journal->workspace_id !== $workspace->id) {
            abort(404, 'Jurnal tidak ditemukan pada workspace ini.');
        }

        $fingerprint = [
            'workspace_id' => $workspace->id,
            'journal_id' => $journal->id,
            'payload' => $requestPayload,
        ];

        return $this->idempotencyService->execute(
            workspaceId: $workspace->id,
            userId: $actor->id,
            endpoint: self::IDEMPOTENCY_ENDPOINT,
            idempotencyKey: $idempotencyKey,
            requestFingerprint: $fingerprint,
            callback: function () use ($workspace, $journal, $actor): array {
                $posted = $this->postWithinTransaction($workspace, $journal, $actor);

                $resourceData = (new JournalEntryResource($posted))->resolve();

                return [
                    'status' => 200,
                    'resource_type' => JournalEntry::class,
                    'resource_id' => $posted->id,
                    'payload' => [
                        'message' => 'Jurnal berhasil diposting.',
                        'journal' => $resourceData,
                    ],
                ];
            },
        );
    }

    /**
     * Eksekusi posting atomik di dalam DB::transaction() yang sudah aktif.
     * Digunakan oleh posting langsung maupun proses reversal jurnal.
     */
    public function postWithinTransaction(
        Workspace $workspace,
        JournalEntry $journal,
        User $actor,
    ): JournalEntry {
        /** @var JournalEntry $locked */
        $locked = JournalEntry::query()
            ->where('id', $journal->id)
            ->where('workspace_id', $workspace->id)
            ->lockForUpdate()
            ->firstOrFail();

        if (! $locked->isDraft()) {
            throw ValidationException::withMessages([
                'journal' => ['Jurnal yang sudah diposting tidak dapat diposting ulang.'],
            ]);
        }

        $this->periodGuard->assertDateIsPostable($workspace, $locked->journal_date);

        $totals = $this->validationService->validateForPosting($locked);

        $year = (int) $locked->journal_date->format('Y');
        $journalNumber = $this->numberGenerator->nextNumber($workspace->id, $year);
        $postedAt = now();

        $locked->journal_number = $journalNumber;
        $locked->total_debit = $totals['total_debit'];
        $locked->total_credit = $totals['total_credit'];
        $locked->status = JournalStatus::POSTED;
        $locked->posted_by = $actor->id;
        $locked->posted_at = $postedAt;
        $locked->save();

        $this->auditService->record(
            workspaceId: $workspace->id,
            journalId: $locked->id,
            eventType: JournalAuditEventType::JOURNAL_POSTED,
            actorId: $actor->id,
            metadata: [
                'journal_number' => $locked->journal_number,
                'journal_date' => $locked->journal_date->format('Y-m-d'),
                'total_debit' => (string) $locked->total_debit,
                'total_credit' => (string) $locked->total_credit,
                'reversal_of_id' => $locked->reversal_of_id,
            ],
            timestamp: $postedAt,
        );

        Log::info('journal.posted', [
            'workspace_id' => $workspace->id,
            'journal_entry_id' => $locked->id,
            'journal_number' => $locked->journal_number,
            'journal_date' => $locked->journal_date->format('Y-m-d'),
            'total_debit' => $locked->total_debit,
            'total_credit' => $locked->total_credit,
            'actor_user_id' => $actor->id,
            'posted_at' => $postedAt->toIso8601String(),
        ]);

        return $locked->load(['lines.account', 'creator', 'poster', 'reverser', 'reverses', 'reversalJournal'])->loadCount('lines');
    }
}
