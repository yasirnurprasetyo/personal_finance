<?php

namespace App\Models;

use App\Enums\SavingsContributionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'workspace_id',
    'savings_goal_id',
    'contribution_date',
    'amount',
    'description',
    'transfer_transaction_id',
    'status',
    'invalidated_at',
    'invalidation_reason',
    'cancelled_by',
    'created_by',
])]
class SavingsGoalContribution extends Model
{
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contribution_date' => 'date:Y-m-d',
            'amount' => 'decimal:2',
            'status' => SavingsContributionStatus::class,
            'invalidated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<SavingsGoal, $this>
     */
    public function savingsGoal(): BelongsTo
    {
        return $this->belongsTo(SavingsGoal::class);
    }

    /**
     * @return BelongsTo<FinancialTransaction, $this>
     */
    public function transferTransaction(): BelongsTo
    {
        return $this->belongsTo(FinancialTransaction::class, 'transfer_transaction_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isValid(): bool
    {
        return $this->status === SavingsContributionStatus::VALID;
    }

    /**
     * @param  Builder<SavingsGoalContribution>  $query
     * @return Builder<SavingsGoalContribution>
     */
    public function scopeForWorkspace(Builder $query, Workspace|string $workspace): Builder
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;

        return $query->where('workspace_id', $workspaceId);
    }
}
