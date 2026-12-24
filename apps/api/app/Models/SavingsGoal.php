<?php

namespace App\Models;

use App\Enums\SavingsGoalStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable([
    'workspace_id',
    'goal_number',
    'name',
    'description',
    'target_amount',
    'start_date',
    'target_date',
    'status',
    'created_by',
])]
class SavingsGoal extends Model
{
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::deleting(function (SavingsGoal $goal): void {
            if ($goal->contributions()->exists()) {
                throw new LogicException('Target tabungan yang sudah memiliki histori kontribusi tidak dapat dihapus secara fisik.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_amount' => 'decimal:2',
            'start_date' => 'date:Y-m-d',
            'target_date' => 'date:Y-m-d',
            'status' => SavingsGoalStatus::class,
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<SavingsGoalContribution, $this>
     */
    public function contributions(): HasMany
    {
        return $this->hasMany(SavingsGoalContribution::class)->orderByDesc('contribution_date')->orderByDesc('created_at');
    }

    /**
     * @return HasMany<SavingsGoalAuditEvent, $this>
     */
    public function auditEvents(): HasMany
    {
        return $this->hasMany(SavingsGoalAuditEvent::class, 'savings_goal_id')->orderBy('event_timestamp');
    }

    /**
     * @param  Builder<SavingsGoal>  $query
     * @return Builder<SavingsGoal>
     */
    public function scopeForWorkspace(Builder $query, Workspace|string $workspace): Builder
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;

        return $query->where('workspace_id', $workspaceId);
    }
}
