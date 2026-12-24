<?php

namespace App\Services;

use App\Enums\JournalStatus;
use App\Enums\SavingsContributionStatus;
use App\Enums\SavingsGoalAuditEventType;
use App\Enums\SavingsGoalStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\FinancialTransaction;
use App\Models\JournalEntry;
use App\Models\SavingsGoal;
use App\Models\SavingsGoalContribution;
use App\Models\User;
use App\Models\Workspace;
use App\Support\DecimalAmount;
use App\Support\HierarchyHelper;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SavingsGoalService
{
    public function __construct(
        private readonly SavingsGoalNumberGenerator $numberGenerator,
        private readonly SavingsGoalAuditService $auditService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, SavingsGoal>
     */
    public function list(Workspace $workspace, array $filters): LengthAwarePaginator
    {
        $query = SavingsGoal::query()
            ->forWorkspace($workspace)
            ->with(['creator'])
            ->withCount('contributions');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.HierarchyHelper::escapeLike(Str::lower($search)).'%';
            $query->where(function ($sub) use ($like): void {
                $sub->whereRaw('LOWER(goal_number) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(COALESCE(description, '')) LIKE ?", [$like]);
            });
        }

        if (isset($filters['status']) && is_string($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        $sortBy = isset($filters['sort_by']) && in_array($filters['sort_by'], [
            'created_at',
            'goal_number',
            'name',
            'start_date',
            'target_date',
            'target_amount',
        ], true) ? (string) $filters['sort_by'] : 'created_at';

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
    public function create(Workspace $workspace, array $data, User $actor): SavingsGoal
    {
        return DB::transaction(function () use ($workspace, $data, $actor): SavingsGoal {
            $startDate = (string) $data['start_date'];
            $targetDate = isset($data['target_date']) && $data['target_date'] !== '' ? (string) $data['target_date'] : null;

            if ($targetDate !== null && $targetDate < $startDate) {
                throw ValidationException::withMessages([
                    'target_date' => ['Tanggal target tidak boleh lebih kecil dari tanggal mulai.'],
                ]);
            }

            $targetAmount = DecimalAmount::parse($data['target_amount'] ?? null);
            if ($targetAmount === null || ! DecimalAmount::isPositive($targetAmount)) {
                throw ValidationException::withMessages([
                    'target_amount' => ['Target tabungan harus lebih besar dari nol.'],
                ]);
            }

            $year = CarbonImmutable::parse($startDate)->year;
            $goalNumber = $this->numberGenerator->nextNumber($workspace->id, $year);

            $goal = SavingsGoal::query()->create([
                'workspace_id' => $workspace->id,
                'goal_number' => $goalNumber,
                'name' => (string) $data['name'],
                'description' => $data['description'] ?? null,
                'target_amount' => $targetAmount,
                'start_date' => $startDate,
                'target_date' => $targetDate,
                'status' => SavingsGoalStatus::ACTIVE,
                'created_by' => $actor->id,
            ]);

            $this->auditService->record(
                workspaceId: $workspace->id,
                savingsGoalId: $goal->id,
                eventType: SavingsGoalAuditEventType::SAVINGS_GOAL_CREATED,
                actorId: $actor->id,
                metadata: [
                    'goal_number' => $goal->goal_number,
                    'name' => $goal->name,
                    'target_amount' => $targetAmount,
                    'start_date' => $startDate,
                    'target_date' => $targetDate,
                ],
            );

            return $goal->load(['creator'])->loadCount('contributions');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Workspace $workspace, SavingsGoal $goal, array $data, User $actor): SavingsGoal
    {
        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $goal, $data, $actor): SavingsGoal {
            /** @var SavingsGoal $locked */
            $locked = SavingsGoal::query()
                ->where('id', $goal->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === SavingsGoalStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'savings_goal' => ['Target tabungan yang sudah dibatalkan (CANCELLED) tidak dapat diubah.'],
                ]);
            }

            $newStart = array_key_exists('start_date', $data)
                ? (string) $data['start_date']
                : $locked->start_date->format('Y-m-d');
            $newTargetDate = array_key_exists('target_date', $data)
                ? ($data['target_date'] !== null && $data['target_date'] !== '' ? (string) $data['target_date'] : null)
                : $locked->target_date?->format('Y-m-d');

            if ($newTargetDate !== null && $newTargetDate < $newStart) {
                throw ValidationException::withMessages([
                    'target_date' => ['Tanggal target tidak boleh lebih kecil dari tanggal mulai.'],
                ]);
            }

            $totalSaved = $this->sumValidContributions($locked->id);

            if (array_key_exists('target_amount', $data)) {
                $newTargetAmount = DecimalAmount::parse($data['target_amount']);
                if ($newTargetAmount === null || ! DecimalAmount::isPositive($newTargetAmount)) {
                    throw ValidationException::withMessages([
                        'target_amount' => ['Target tabungan harus lebih besar dari nol.'],
                    ]);
                }
                if (bccomp($newTargetAmount, $totalSaved, 2) === -1) {
                    throw ValidationException::withMessages([
                        'target_amount' => ['Target tabungan tidak boleh lebih kecil dari total kontribusi sah yang sudah tercatat.'],
                    ]);
                }
                $locked->target_amount = $newTargetAmount;
            }

            if (array_key_exists('name', $data)) {
                $locked->name = (string) $data['name'];
            }
            if (array_key_exists('description', $data)) {
                $locked->description = $data['description'];
            }
            if (array_key_exists('status', $data) && $data['status'] === SavingsGoalStatus::CANCELLED->value) {
                $locked->status = SavingsGoalStatus::CANCELLED;
            } elseif ($locked->status !== SavingsGoalStatus::PAUSED) {
                $locked->status = bccomp($totalSaved, (string) $locked->target_amount, 2) >= 0
                    ? SavingsGoalStatus::COMPLETED
                    : SavingsGoalStatus::ACTIVE;
            }

            $locked->start_date = $newStart;
            $locked->target_date = $newTargetDate;
            $locked->save();

            $this->auditService->record(
                workspaceId: $workspace->id,
                savingsGoalId: $locked->id,
                eventType: SavingsGoalAuditEventType::SAVINGS_GOAL_UPDATED,
                actorId: $actor->id,
                metadata: [
                    'goal_number' => $locked->goal_number,
                    'target_amount' => (string) $locked->target_amount,
                    'status' => $locked->status->value,
                ],
            );

            return $locked->load(['creator'])->loadCount('contributions');
        });
    }

    public function delete(Workspace $workspace, SavingsGoal $goal): void
    {
        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        DB::transaction(function () use ($workspace, $goal): void {
            /** @var SavingsGoal $locked */
            $locked = SavingsGoal::query()
                ->where('id', $goal->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->contributions()->exists()) {
                throw ValidationException::withMessages([
                    'savings_goal' => ['Target tabungan yang sudah memiliki histori kontribusi tidak dapat dihapus secara permanen.'],
                ]);
            }

            $locked->delete();
        });
    }

    public function pause(Workspace $workspace, SavingsGoal $goal, User $actor): SavingsGoal
    {
        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $goal, $actor): SavingsGoal {
            /** @var SavingsGoal $locked */
            $locked = SavingsGoal::query()
                ->where('id', $goal->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SavingsGoalStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'savings_goal' => ['Hanya target tabungan berstatus ACTIVE yang dapat dijeda.'],
                ]);
            }

            $locked->status = SavingsGoalStatus::PAUSED;
            $locked->save();

            $this->auditService->record(
                workspaceId: $workspace->id,
                savingsGoalId: $locked->id,
                eventType: SavingsGoalAuditEventType::SAVINGS_GOAL_PAUSED,
                actorId: $actor->id,
                metadata: ['goal_number' => $locked->goal_number],
            );

            return $locked->load(['creator'])->loadCount('contributions');
        });
    }

    public function resume(Workspace $workspace, SavingsGoal $goal, User $actor): SavingsGoal
    {
        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $goal, $actor): SavingsGoal {
            /** @var SavingsGoal $locked */
            $locked = SavingsGoal::query()
                ->where('id', $goal->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SavingsGoalStatus::PAUSED) {
                throw ValidationException::withMessages([
                    'savings_goal' => ['Hanya target tabungan berstatus PAUSED yang dapat dilanjutkan.'],
                ]);
            }

            $totalSaved = $this->sumValidContributions($locked->id);
            $locked->status = bccomp($totalSaved, (string) $locked->target_amount, 2) >= 0
                ? SavingsGoalStatus::COMPLETED
                : SavingsGoalStatus::ACTIVE;
            $locked->save();

            $this->auditService->record(
                workspaceId: $workspace->id,
                savingsGoalId: $locked->id,
                eventType: SavingsGoalAuditEventType::SAVINGS_GOAL_RESUMED,
                actorId: $actor->id,
                metadata: [
                    'goal_number' => $locked->goal_number,
                    'status' => $locked->status->value,
                ],
            );

            return $locked->load(['creator'])->loadCount('contributions');
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, SavingsGoalContribution>
     */
    public function listContributions(Workspace $workspace, SavingsGoal $goal, array $filters): LengthAwarePaginator
    {
        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        $query = SavingsGoalContribution::query()
            ->forWorkspace($workspace)
            ->where('savings_goal_id', $goal->id)
            ->with(['transferTransaction', 'creator', 'canceller']);

        if (isset($filters['status']) && is_string($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        $query->orderByDesc('contribution_date')->orderByDesc('created_at');

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;
        $perPage = max(1, min(100, $perPage));

        return $query->paginate($perPage);
    }

    /**
     * Catat kontribusi progres tabungan tanpa membuat journal entry atau mengubah saldo Kas/Bank.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordContribution(Workspace $workspace, SavingsGoal $goal, array $data, User $actor): SavingsGoalContribution
    {
        if ($goal->workspace_id !== $workspace->id) {
            abort(404, 'Target tabungan tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $goal, $data, $actor): SavingsGoalContribution {
            /** @var SavingsGoal $lockedGoal */
            $lockedGoal = SavingsGoal::query()
                ->where('id', $goal->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedGoal->status !== SavingsGoalStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'savings_goal' => ["Target tabungan berstatus {$lockedGoal->status->value} tidak dapat menerima kontribusi baru."],
                ]);
            }

            $amount = DecimalAmount::parse($data['amount'] ?? null);
            if ($amount === null || ! DecimalAmount::isPositive($amount)) {
                throw ValidationException::withMessages([
                    'amount' => ['Nominal kontribusi harus lebih besar dari nol.'],
                ]);
            }

            $contributionDate = (string) $data['contribution_date'];
            if ($contributionDate < $lockedGoal->start_date->format('Y-m-d')) {
                throw ValidationException::withMessages([
                    'contribution_date' => ['Tanggal kontribusi tidak boleh lebih awal dari tanggal mulai target tabungan.'],
                ]);
            }

            $totalSaved = $this->sumValidContributions($lockedGoal->id);
            $remainingTarget = bcsub((string) $lockedGoal->target_amount, $totalSaved, 2);

            if (bccomp($amount, $remainingTarget, 2) === 1) {
                throw ValidationException::withMessages([
                    'amount' => ['Nominal kontribusi tidak boleh melebihi sisa target tabungan saat ini.'],
                ]);
            }

            $transferId = isset($data['transfer_transaction_id']) && is_string($data['transfer_transaction_id']) && $data['transfer_transaction_id'] !== ''
                ? $data['transfer_transaction_id']
                : null;

            if ($transferId !== null) {
                /** @var FinancialTransaction|null $transfer */
                $transfer = FinancialTransaction::query()
                    ->where('id', $transferId)
                    ->where('workspace_id', $workspace->id)
                    ->with('journalEntry')
                    ->lockForUpdate()
                    ->first();

                if ($transfer === null) {
                    throw ValidationException::withMessages([
                        'transfer_transaction_id' => ['Transaksi transfer tidak ditemukan pada workspace ini.'],
                    ]);
                }

                if ($transfer->transaction_type !== TransactionType::TRANSFER) {
                    throw ValidationException::withMessages([
                        'transfer_transaction_id' => ['Transaksi referensi kontribusi harus berjenis TRANSFER.'],
                    ]);
                }

                if ($transfer->status !== TransactionStatus::POSTED || $transfer->journalEntry === null || $transfer->journalEntry->status !== JournalStatus::POSTED) {
                    throw ValidationException::withMessages([
                        'transfer_transaction_id' => ['Transaksi transfer referensi harus berstatus POSTED.'],
                    ]);
                }

                if ($transfer->journalEntry->isReversed()) {
                    throw ValidationException::withMessages([
                        'transfer_transaction_id' => ['Transaksi transfer yang jurnalnya telah dibalikkan tidak dapat digunakan untuk kontribusi.'],
                    ]);
                }

                if ($contributionDate < $transfer->transaction_date->format('Y-m-d')) {
                    throw ValidationException::withMessages([
                        'contribution_date' => ['Tanggal kontribusi tidak boleh lebih awal dari tanggal transaksi transfer referensi.'],
                    ]);
                }

                if (bccomp((string) $transfer->amount, $amount, 2) === -1) {
                    throw ValidationException::withMessages([
                        'amount' => ['Nominal kontribusi tidak boleh melebihi nominal transaksi transfer referensi.'],
                    ]);
                }

                $alreadyLinked = SavingsGoalContribution::query()
                    ->where('transfer_transaction_id', $transfer->id)
                    ->where('status', SavingsContributionStatus::VALID->value)
                    ->exists();

                if ($alreadyLinked) {
                    throw ValidationException::withMessages([
                        'transfer_transaction_id' => ['Transaksi transfer ini sudah digunakan pada kontribusi tabungan lain.'],
                    ]);
                }
            }

            $contribution = SavingsGoalContribution::query()->create([
                'workspace_id' => $workspace->id,
                'savings_goal_id' => $lockedGoal->id,
                'contribution_date' => $contributionDate,
                'amount' => $amount,
                'description' => $data['description'] ?? null,
                'transfer_transaction_id' => $transferId,
                'status' => SavingsContributionStatus::VALID,
                'created_by' => $actor->id,
            ]);

            $newTotalSaved = bcadd($totalSaved, $amount, 2);
            if (bccomp($newTotalSaved, (string) $lockedGoal->target_amount, 2) >= 0) {
                $lockedGoal->status = SavingsGoalStatus::COMPLETED;
                $lockedGoal->save();
            }

            $this->auditService->record(
                workspaceId: $workspace->id,
                savingsGoalId: $lockedGoal->id,
                eventType: SavingsGoalAuditEventType::SAVINGS_CONTRIBUTION_CREATED,
                actorId: $actor->id,
                metadata: [
                    'goal_number' => $lockedGoal->goal_number,
                    'contribution_id' => $contribution->id,
                    'amount' => $amount,
                    'transfer_transaction_id' => $transferId,
                    'total_saved' => $newTotalSaved,
                ],
            );

            return $contribution->load(['transferTransaction', 'creator', 'canceller']);
        });
    }

    public function cancelContribution(
        Workspace $workspace,
        SavingsGoal $goal,
        SavingsGoalContribution $contribution,
        User $actor,
        ?string $reason = null,
    ): SavingsGoalContribution {
        if ($goal->workspace_id !== $workspace->id || $contribution->savings_goal_id !== $goal->id) {
            abort(404, 'Kontribusi target tabungan tidak ditemukan.');
        }

        return DB::transaction(function () use ($workspace, $goal, $contribution, $actor, $reason): SavingsGoalContribution {
            /** @var SavingsGoal $lockedGoal */
            $lockedGoal = SavingsGoal::query()
                ->where('id', $goal->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var SavingsGoalContribution $lockedContrib */
            $lockedContrib = SavingsGoalContribution::query()
                ->where('id', $contribution->id)
                ->where('savings_goal_id', $lockedGoal->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedContrib->isValid()) {
                throw ValidationException::withMessages([
                    'contribution' => ['Kontribusi ini sudah dibatalkan atau dinonaktifkan sebelumnya.'],
                ]);
            }

            $lockedContrib->status = SavingsContributionStatus::CANCELLED;
            $lockedContrib->invalidated_at = now();
            $lockedContrib->invalidation_reason = $reason !== null && trim($reason) !== ''
                ? trim($reason)
                : 'Dibatalkan oleh pengguna.';
            $lockedContrib->cancelled_by = $actor->id;
            $lockedContrib->save();

            $newTotalSaved = $this->sumValidContributions($lockedGoal->id);
            if ($lockedGoal->status === SavingsGoalStatus::COMPLETED && bccomp($newTotalSaved, (string) $lockedGoal->target_amount, 2) === -1) {
                $lockedGoal->status = SavingsGoalStatus::ACTIVE;
                $lockedGoal->save();
            }

            $this->auditService->record(
                workspaceId: $workspace->id,
                savingsGoalId: $lockedGoal->id,
                eventType: SavingsGoalAuditEventType::SAVINGS_CONTRIBUTION_CANCELLED,
                actorId: $actor->id,
                metadata: [
                    'goal_number' => $lockedGoal->goal_number,
                    'contribution_id' => $lockedContrib->id,
                    'amount' => (string) $lockedContrib->amount,
                    'reason' => $lockedContrib->invalidation_reason,
                    'total_saved' => $newTotalSaved,
                ],
            );

            return $lockedContrib->load(['transferTransaction', 'creator', 'canceller']);
        });
    }

    /**
     * Dipanggil atomik ketika jurnal transfer dibalikkan di Phase 6C:
     * menonaktifkan kontribusi yang tertaut dan mengembalikan status goal COMPLETED -> ACTIVE bila perlu.
     */
    public function invalidateByReversedTransferJournal(JournalEntry $originalJournal, User $actor): void
    {
        $transfer = FinancialTransaction::query()
            ->where('journal_entry_id', $originalJournal->id)
            ->where('transaction_type', TransactionType::TRANSFER->value)
            ->first();

        if ($transfer === null) {
            return;
        }

        $contributions = SavingsGoalContribution::query()
            ->where('transfer_transaction_id', $transfer->id)
            ->where('status', SavingsContributionStatus::VALID->value)
            ->lockForUpdate()
            ->get();

        foreach ($contributions as $contrib) {
            /** @var SavingsGoal $goal */
            $goal = SavingsGoal::query()
                ->where('id', $contrib->savings_goal_id)
                ->lockForUpdate()
                ->firstOrFail();

            $contrib->status = SavingsContributionStatus::INVALIDATED_BY_REVERSAL;
            $contrib->invalidated_at = now();
            $contrib->invalidation_reason = 'Transaksi transfer referensi dibalikkan melalui jurnal pembalik.';
            $contrib->cancelled_by = $actor->id;
            $contrib->save();

            $newTotalSaved = $this->sumValidContributions($goal->id);
            if ($goal->status === SavingsGoalStatus::COMPLETED && bccomp($newTotalSaved, (string) $goal->target_amount, 2) === -1) {
                $goal->status = SavingsGoalStatus::ACTIVE;
                $goal->save();
            }

            $this->auditService->record(
                workspaceId: $goal->workspace_id,
                savingsGoalId: $goal->id,
                eventType: SavingsGoalAuditEventType::SAVINGS_CONTRIBUTION_CANCELLED,
                actorId: $actor->id,
                metadata: [
                    'goal_number' => $goal->goal_number,
                    'contribution_id' => $contrib->id,
                    'transfer_transaction_id' => $transfer->id,
                    'journal_entry_id' => $originalJournal->id,
                    'reason' => $contrib->invalidation_reason,
                    'total_saved' => $newTotalSaved,
                ],
            );
        }
    }

    /**
     * @return array{
     *     savings_goal_id: string,
     *     goal_number: string,
     *     name: string,
     *     status: string,
     *     status_label: string,
     *     target_amount: string,
     *     total_saved: string,
     *     remaining_target: string,
     *     progress_percentage: string,
     *     valid_contributions_count: int
     * }
     */
    public function calculateProgress(SavingsGoal $goal): array
    {
        $validRows = SavingsGoalContribution::query()
            ->where('savings_goal_id', $goal->id)
            ->where('status', SavingsContributionStatus::VALID->value)
            ->get(['amount']);

        $totalSaved = '0.00';
        foreach ($validRows as $row) {
            $totalSaved = bcadd($totalSaved, (string) $row->amount, 2);
        }

        $targetAmount = bcadd((string) $goal->target_amount, '0.00', 2);
        $remainingTarget = bcsub($targetAmount, $totalSaved, 2);
        if (bccomp($remainingTarget, '0.00', 2) === -1) {
            $remainingTarget = '0.00';
        }

        $progressPct = DecimalAmount::isPositive($targetAmount)
            ? bcdiv(bcmul($totalSaved, '100', 4), $targetAmount, 2)
            : '0.00';

        return [
            'savings_goal_id' => $goal->id,
            'goal_number' => $goal->goal_number,
            'name' => $goal->name,
            'status' => $goal->status->value,
            'status_label' => $goal->status->label(),
            'target_amount' => $targetAmount,
            'total_saved' => $totalSaved,
            'remaining_target' => $remainingTarget,
            'progress_percentage' => $progressPct,
            'valid_contributions_count' => $validRows->count(),
        ];
    }

    public function sumValidContributions(string $savingsGoalId): string
    {
        $rows = SavingsGoalContribution::query()
            ->where('savings_goal_id', $savingsGoalId)
            ->where('status', SavingsContributionStatus::VALID->value)
            ->get(['amount']);

        $total = '0.00';
        foreach ($rows as $row) {
            $total = bcadd($total, (string) $row->amount, 2);
        }

        return $total;
    }
}
