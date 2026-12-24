<?php

namespace App\Models;

use App\Enums\BudgetPeriodType;
use App\Enums\BudgetStatus;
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
    'budget_number',
    'name',
    'description',
    'period_type',
    'start_date',
    'end_date',
    'status',
    'activated_at',
    'closed_at',
    'created_by',
])]
class Budget extends Model
{
    use HasFactory, HasUuids;

    protected static function booted(): void
    {
        static::deleting(function (Budget $budget): void {
            if ($budget->getRawOriginal('status') !== BudgetStatus::DRAFT->value) {
                throw new LogicException('Budget yang sudah diaktifkan atau ditutup tidak dapat dihapus secara fisik.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_type' => BudgetPeriodType::class,
            'status' => BudgetStatus::class,
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'activated_at' => 'datetime',
            'closed_at' => 'datetime',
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
     * @return HasMany<BudgetItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BudgetItem::class)->orderBy('created_at');
    }

    /**
     * @return HasMany<BudgetAuditEvent, $this>
     */
    public function auditEvents(): HasMany
    {
        return $this->hasMany(BudgetAuditEvent::class, 'budget_id')->orderBy('event_timestamp');
    }

    public function isDraft(): bool
    {
        return $this->status === BudgetStatus::DRAFT;
    }

    public function isActive(): bool
    {
        return $this->status === BudgetStatus::ACTIVE;
    }

    public function isClosed(): bool
    {
        return $this->status === BudgetStatus::CLOSED;
    }

    /**
     * @param  Builder<Budget>  $query
     * @return Builder<Budget>
     */
    public function scopeForWorkspace(Builder $query, Workspace|string $workspace): Builder
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : $workspace;

        return $query->where('workspace_id', $workspaceId);
    }
}
