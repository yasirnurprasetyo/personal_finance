<?php

namespace App\Services;

use App\Enums\BudgetAuditEventType;
use App\Enums\BudgetPeriodType;
use App\Enums\BudgetStatus;
use App\Enums\CategoryType;
use App\Models\Budget;
use App\Models\BudgetItem;
use App\Models\Category;
use App\Models\User;
use App\Models\Workspace;
use App\Support\DecimalAmount;
use App\Support\HierarchyHelper;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BudgetService
{
    /** @var array<int, string> */
    public const DETAIL_RELATIONS = [
        'items.category',
        'creator',
    ];

    public function __construct(
        private readonly BudgetNumberGenerator $numberGenerator,
        private readonly BudgetAuditService $auditService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Budget>
     */
    public function list(Workspace $workspace, array $filters): LengthAwarePaginator
    {
        $query = Budget::query()
            ->forWorkspace($workspace)
            ->with(self::DETAIL_RELATIONS)
            ->withCount('items');

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.HierarchyHelper::escapeLike(Str::lower($search)).'%';
            $query->where(function ($sub) use ($like): void {
                $sub->whereRaw('LOWER(budget_number) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(COALESCE(description, '')) LIKE ?", [$like]);
            });
        }

        if (isset($filters['status']) && is_string($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['period_type']) && is_string($filters['period_type']) && $filters['period_type'] !== '') {
            $query->where('period_type', $filters['period_type']);
        }

        $sortBy = isset($filters['sort_by']) && in_array($filters['sort_by'], [
            'created_at',
            'start_date',
            'end_date',
            'budget_number',
            'name',
        ], true) ? (string) $filters['sort_by'] : 'start_date';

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
    public function create(Workspace $workspace, array $data, User $actor): Budget
    {
        return DB::transaction(function () use ($workspace, $data, $actor): Budget {
            $startDate = (string) $data['start_date'];
            $endDate = (string) $data['end_date'];
            $this->assertValidDateRange($startDate, $endDate);

            $year = CarbonImmutable::parse($startDate)->year;
            $budgetNumber = $this->numberGenerator->nextNumber($workspace->id, $year);

            $budget = Budget::query()->create([
                'workspace_id' => $workspace->id,
                'budget_number' => $budgetNumber,
                'name' => (string) $data['name'],
                'description' => $data['description'] ?? null,
                'period_type' => BudgetPeriodType::from((string) $data['period_type']),
                'start_date' => $startDate,
                'end_date' => $endDate,
                'status' => BudgetStatus::DRAFT,
                'created_by' => $actor->id,
            ]);

            $this->auditService->record(
                workspaceId: $workspace->id,
                budgetId: $budget->id,
                eventType: BudgetAuditEventType::BUDGET_CREATED,
                actorId: $actor->id,
                metadata: [
                    'budget_number' => $budget->budget_number,
                    'name' => $budget->name,
                    'period_type' => $budget->period_type->value,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                ],
            );

            $items = $data['items'] ?? [];
            if (is_array($items) && $items !== []) {
                $seenCategories = [];
                foreach ($items as $rawItem) {
                    $categoryId = (string) $rawItem['category_id'];
                    if (in_array($categoryId, $seenCategories, true)) {
                        throw ValidationException::withMessages([
                            'items' => ['Kategori pengeluaran tidak boleh duplikat dalam satu anggaran.'],
                        ]);
                    }
                    $seenCategories[] = $categoryId;

                    $category = $this->resolveExpenseCategory($workspace->id, $categoryId);
                    $amount = $this->parsePositiveAmount($rawItem['planned_amount'] ?? null);

                    $item = BudgetItem::query()->create([
                        'budget_id' => $budget->id,
                        'category_id' => $category->id,
                        'planned_amount' => $amount,
                        'description' => $rawItem['description'] ?? null,
                    ]);

                    $this->auditService->record(
                        workspaceId: $workspace->id,
                        budgetId: $budget->id,
                        eventType: BudgetAuditEventType::BUDGET_ITEM_CREATED,
                        actorId: $actor->id,
                        metadata: [
                            'item_id' => $item->id,
                            'category_id' => $category->id,
                            'category_name' => $category->name,
                            'planned_amount' => $amount,
                        ],
                    );
                }
            }

            return $budget->load(self::DETAIL_RELATIONS)->loadCount('items');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Workspace $workspace, Budget $budget, array $data, User $actor): Budget
    {
        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $budget, $data, $actor): Budget {
            /** @var Budget $locked */
            $locked = Budget::query()
                ->where('id', $budget->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isClosed()) {
                throw ValidationException::withMessages([
                    'budget' => ['Anggaran yang sudah ditutup (CLOSED) tidak dapat diubah.'],
                ]);
            }

            $newStart = array_key_exists('start_date', $data)
                ? (string) $data['start_date']
                : $locked->start_date->format('Y-m-d');
            $newEnd = array_key_exists('end_date', $data)
                ? (string) $data['end_date']
                : $locked->end_date->format('Y-m-d');
            $this->assertValidDateRange($newStart, $newEnd);

            if ($locked->isActive()) {
                $categoryIds = $locked->items()->pluck('category_id')->all();
                $this->assertNoActiveCategoryPeriodOverlap(
                    workspaceId: $workspace->id,
                    startDate: $newStart,
                    endDate: $newEnd,
                    categoryIds: $categoryIds,
                    ignoreBudgetId: $locked->id,
                );
            }

            if (array_key_exists('name', $data)) {
                $locked->name = (string) $data['name'];
            }
            if (array_key_exists('description', $data)) {
                $locked->description = $data['description'];
            }
            if (array_key_exists('period_type', $data)) {
                $locked->period_type = BudgetPeriodType::from((string) $data['period_type']);
            }
            $locked->start_date = $newStart;
            $locked->end_date = $newEnd;
            $locked->save();

            $this->auditService->record(
                workspaceId: $workspace->id,
                budgetId: $locked->id,
                eventType: BudgetAuditEventType::BUDGET_UPDATED,
                actorId: $actor->id,
                metadata: [
                    'budget_number' => $locked->budget_number,
                    'status' => $locked->status->value,
                    'name' => $locked->name,
                    'start_date' => $newStart,
                    'end_date' => $newEnd,
                ],
            );

            return $locked->load(self::DETAIL_RELATIONS)->loadCount('items');
        });
    }

    public function deleteDraft(Workspace $workspace, Budget $budget): void
    {
        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        DB::transaction(function () use ($workspace, $budget): void {
            /** @var Budget $locked */
            $locked = Budget::query()
                ->where('id', $budget->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'budget' => ['Hanya anggaran berstatus DRAFT yang dapat dihapus secara permanen.'],
                ]);
            }

            $locked->delete();
        });
    }

    public function activate(Workspace $workspace, Budget $budget, User $actor): Budget
    {
        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $budget, $actor): Budget {
            /** @var Budget $locked */
            $locked = Budget::query()
                ->where('id', $budget->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'budget' => ['Hanya anggaran berstatus DRAFT yang dapat diaktifkan.'],
                ]);
            }

            $items = $locked->items()->with('category')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => ['Anggaran minimal harus memiliki satu item alokasi sebelum diaktifkan.'],
                ]);
            }

            $categoryIds = [];
            foreach ($items as $item) {
                $this->resolveExpenseCategory($workspace->id, $item->category_id);
                $categoryIds[] = $item->category_id;
            }

            $this->assertNoActiveCategoryPeriodOverlap(
                workspaceId: $workspace->id,
                startDate: $locked->start_date->format('Y-m-d'),
                endDate: $locked->end_date->format('Y-m-d'),
                categoryIds: $categoryIds,
                ignoreBudgetId: $locked->id,
            );

            $locked->status = BudgetStatus::ACTIVE;
            $locked->activated_at = now();
            $locked->save();

            $this->auditService->record(
                workspaceId: $workspace->id,
                budgetId: $locked->id,
                eventType: BudgetAuditEventType::BUDGET_ACTIVATED,
                actorId: $actor->id,
                metadata: [
                    'budget_number' => $locked->budget_number,
                    'items_count' => $items->count(),
                ],
            );

            return $locked->load(self::DETAIL_RELATIONS)->loadCount('items');
        });
    }

    public function close(Workspace $workspace, Budget $budget, User $actor): Budget
    {
        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $budget, $actor): Budget {
            /** @var Budget $locked */
            $locked = Budget::query()
                ->where('id', $budget->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isActive()) {
                throw ValidationException::withMessages([
                    'budget' => ['Hanya anggaran berstatus ACTIVE yang dapat ditutup.'],
                ]);
            }

            $locked->status = BudgetStatus::CLOSED;
            $locked->closed_at = now();
            $locked->save();

            $this->auditService->record(
                workspaceId: $workspace->id,
                budgetId: $locked->id,
                eventType: BudgetAuditEventType::BUDGET_CLOSED,
                actorId: $actor->id,
                metadata: [
                    'budget_number' => $locked->budget_number,
                ],
            );

            return $locked->load(self::DETAIL_RELATIONS)->loadCount('items');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addItem(Workspace $workspace, Budget $budget, array $data, User $actor): BudgetItem
    {
        if ($budget->workspace_id !== $workspace->id) {
            abort(404, 'Anggaran tidak ditemukan pada workspace ini.');
        }

        return DB::transaction(function () use ($workspace, $budget, $data, $actor): BudgetItem {
            /** @var Budget $locked */
            $locked = Budget::query()
                ->where('id', $budget->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isClosed()) {
                throw ValidationException::withMessages([
                    'budget' => ['Alokasi tidak dapat ditambahkan ketika anggaran berstatus CLOSED.'],
                ]);
            }

            $category = $this->resolveExpenseCategory($workspace->id, (string) $data['category_id']);
            $amount = $this->parsePositiveAmount($data['planned_amount'] ?? null);

            if ($locked->items()->where('category_id', $category->id)->exists()) {
                throw ValidationException::withMessages([
                    'category_id' => ['Kategori pengeluaran ini sudah terdaftar pada anggaran yang sama.'],
                ]);
            }

            if ($locked->isActive()) {
                $this->assertNoActiveCategoryPeriodOverlap(
                    workspaceId: $workspace->id,
                    startDate: $locked->start_date->format('Y-m-d'),
                    endDate: $locked->end_date->format('Y-m-d'),
                    categoryIds: [$category->id],
                    ignoreBudgetId: $locked->id,
                );
            }

            $item = BudgetItem::query()->create([
                'budget_id' => $locked->id,
                'category_id' => $category->id,
                'planned_amount' => $amount,
                'description' => $data['description'] ?? null,
            ]);

            $this->auditService->record(
                workspaceId: $workspace->id,
                budgetId: $locked->id,
                eventType: BudgetAuditEventType::BUDGET_ITEM_CREATED,
                actorId: $actor->id,
                metadata: [
                    'item_id' => $item->id,
                    'category_id' => $category->id,
                    'category_name' => $category->name,
                    'planned_amount' => $amount,
                ],
            );

            return $item->load('category');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateItem(Workspace $workspace, Budget $budget, BudgetItem $item, array $data, User $actor): BudgetItem
    {
        if ($budget->workspace_id !== $workspace->id || $item->budget_id !== $budget->id) {
            abort(404, 'Item anggaran tidak ditemukan pada anggaran ini.');
        }

        return DB::transaction(function () use ($workspace, $budget, $item, $data, $actor): BudgetItem {
            /** @var Budget $lockedBudget */
            $lockedBudget = Budget::query()
                ->where('id', $budget->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBudget->isClosed()) {
                throw ValidationException::withMessages([
                    'budget' => ['Alokasi tidak dapat diubah ketika anggaran berstatus CLOSED.'],
                ]);
            }

            /** @var BudgetItem $lockedItem */
            $lockedItem = BudgetItem::query()
                ->where('id', $item->id)
                ->where('budget_id', $lockedBudget->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (array_key_exists('category_id', $data) && $data['category_id'] !== $lockedItem->category_id) {
                $category = $this->resolveExpenseCategory($workspace->id, (string) $data['category_id']);

                if ($lockedBudget->items()->where('category_id', $category->id)->where('id', '!=', $lockedItem->id)->exists()) {
                    throw ValidationException::withMessages([
                        'category_id' => ['Kategori pengeluaran ini sudah terdaftar pada anggaran yang sama.'],
                    ]);
                }

                if ($lockedBudget->isActive()) {
                    $this->assertNoActiveCategoryPeriodOverlap(
                        workspaceId: $workspace->id,
                        startDate: $lockedBudget->start_date->format('Y-m-d'),
                        endDate: $lockedBudget->end_date->format('Y-m-d'),
                        categoryIds: [$category->id],
                        ignoreBudgetId: $lockedBudget->id,
                    );
                }

                $lockedItem->category_id = $category->id;
            }

            if (array_key_exists('planned_amount', $data)) {
                $lockedItem->planned_amount = $this->parsePositiveAmount($data['planned_amount']);
            }

            if (array_key_exists('description', $data)) {
                $lockedItem->description = $data['description'];
            }

            $lockedItem->save();

            $this->auditService->record(
                workspaceId: $workspace->id,
                budgetId: $lockedBudget->id,
                eventType: BudgetAuditEventType::BUDGET_ITEM_UPDATED,
                actorId: $actor->id,
                metadata: [
                    'item_id' => $lockedItem->id,
                    'category_id' => $lockedItem->category_id,
                    'planned_amount' => (string) $lockedItem->planned_amount,
                ],
            );

            return $lockedItem->load('category');
        });
    }

    public function deleteItem(Workspace $workspace, Budget $budget, BudgetItem $item, User $actor): void
    {
        if ($budget->workspace_id !== $workspace->id || $item->budget_id !== $budget->id) {
            abort(404, 'Item anggaran tidak ditemukan pada anggaran ini.');
        }

        DB::transaction(function () use ($workspace, $budget, $item, $actor): void {
            /** @var Budget $lockedBudget */
            $lockedBudget = Budget::query()
                ->where('id', $budget->id)
                ->where('workspace_id', $workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBudget->isClosed()) {
                throw ValidationException::withMessages([
                    'budget' => ['Alokasi tidak dapat dihapus ketika anggaran berstatus CLOSED.'],
                ]);
            }

            if ($lockedBudget->isActive() && $lockedBudget->items()->count() <= 1) {
                throw ValidationException::withMessages([
                    'items' => ['Anggaran aktif minimal harus mempertahankan satu item alokasi.'],
                ]);
            }

            /** @var BudgetItem $lockedItem */
            $lockedItem = BudgetItem::query()
                ->where('id', $item->id)
                ->where('budget_id', $lockedBudget->id)
                ->lockForUpdate()
                ->firstOrFail();

            $itemId = $lockedItem->id;
            $categoryId = $lockedItem->category_id;
            $plannedAmount = (string) $lockedItem->planned_amount;
            $lockedItem->delete();

            $this->auditService->record(
                workspaceId: $workspace->id,
                budgetId: $lockedBudget->id,
                eventType: BudgetAuditEventType::BUDGET_ITEM_DELETED,
                actorId: $actor->id,
                metadata: [
                    'item_id' => $itemId,
                    'category_id' => $categoryId,
                    'planned_amount' => $plannedAmount,
                ],
            );
        });
    }

    private function assertValidDateRange(string $startDate, string $endDate): void
    {
        if ($endDate < $startDate) {
            throw ValidationException::withMessages([
                'end_date' => ['Tanggal berakhir anggaran tidak boleh lebih kecil dari tanggal mulai.'],
            ]);
        }
    }

    private function resolveExpenseCategory(string $workspaceId, string $categoryId): Category
    {
        /** @var Category|null $category */
        $category = Category::query()
            ->where('id', $categoryId)
            ->where('workspace_id', $workspaceId)
            ->first();

        if ($category === null) {
            throw ValidationException::withMessages([
                'category_id' => ['Kategori tidak ditemukan pada workspace aktif.'],
            ]);
        }

        if (! $category->is_active) {
            throw ValidationException::withMessages([
                'category_id' => ['Kategori anggaran harus berstatus aktif.'],
            ]);
        }

        if ($category->type !== CategoryType::EXPENSE) {
            throw ValidationException::withMessages([
                'category_id' => ['Kategori anggaran harus bertipe EXPENSE.'],
            ]);
        }

        return $category;
    }

    private function parsePositiveAmount(mixed $raw): string
    {
        $amount = DecimalAmount::parse($raw);
        if ($amount === null || ! DecimalAmount::isPositive($amount)) {
            throw ValidationException::withMessages([
                'planned_amount' => ['Nominal alokasi anggaran harus lebih besar dari nol.'],
            ]);
        }

        return $amount;
    }

    /**
     * Mencegah dua anggaran ACTIVE memiliki kategori EXPENSE yang sama pada rentang tanggal
     * yang bertumpang tindih sehingga transaksi pengeluaran tidak terhitung ganda.
     *
     * @param  array<int, string>  $categoryIds
     */
    private function assertNoActiveCategoryPeriodOverlap(
        string $workspaceId,
        string $startDate,
        string $endDate,
        array $categoryIds,
        ?string $ignoreBudgetId = null,
    ): void {
        if ($categoryIds === []) {
            return;
        }

        $overlapping = Budget::query()
            ->where('workspace_id', $workspaceId)
            ->where('status', BudgetStatus::ACTIVE->value)
            ->when($ignoreBudgetId !== null, fn ($q) => $q->where('id', '!=', $ignoreBudgetId))
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->whereHas('items', fn ($q) => $q->whereIn('category_id', $categoryIds))
            ->with(['items' => fn ($q) => $q->whereIn('category_id', $categoryIds)->with('category')])
            ->lockForUpdate()
            ->first();

        if ($overlapping !== null) {
            $categoryNames = $overlapping->items
                ->map(fn (BudgetItem $item): string => $item->category?->name ?? $item->category_id)
                ->implode(', ');

            throw ValidationException::withMessages([
                'category_id' => [
                    "Kategori ({$categoryNames}) sudah tercakup pada anggaran aktif {$overlapping->budget_number} pada periode yang tumpang tindih.",
                ],
            ]);
        }
    }
}
