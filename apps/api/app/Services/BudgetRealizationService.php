<?php

namespace App\Services;

use App\Enums\BudgetRealizationStatus;
use App\Enums\JournalStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Budget;
use App\Models\BudgetItem;
use App\Models\FinancialTransaction;
use App\Support\DecimalAmount;

/**
 * Menghitung realisasi anggaran secara deterministik dengan aritmetika desimal eksak
 * langsung dari transaksi EXPENSE berstatus POSTED yang jurnalnya tidak dibalikkan.
 */
class BudgetRealizationService
{
    /**
     * @return array{
     *     budget_id: string,
     *     budget_number: string,
     *     name: string,
     *     period_type: string,
     *     start_date: string,
     *     end_date: string,
     *     status: string,
     *     planned_amount: string,
     *     actual_amount: string,
     *     remaining_amount: string,
     *     usage_percentage: string,
     *     realization_status: string,
     *     realization_status_label: string,
     *     items: array<int, array<string, mixed>>
     * }
     */
    public function calculate(Budget $budget): array
    {
        $budget->loadMissing(['items.category']);

        $categoryIds = $budget->items
            ->pluck('category_id')
            ->unique()
            ->values()
            ->all();

        /** @var array<string, string> $actualByCategory */
        $actualByCategory = [];

        if ($categoryIds !== []) {
            $transactions = FinancialTransaction::query()
                ->where('workspace_id', $budget->workspace_id)
                ->where('transaction_type', TransactionType::EXPENSE->value)
                ->where('status', TransactionStatus::POSTED->value)
                ->whereIn('category_id', $categoryIds)
                ->whereDate('transaction_date', '>=', $budget->start_date->format('Y-m-d'))
                ->whereDate('transaction_date', '<=', $budget->end_date->format('Y-m-d'))
                ->whereHas('journalEntry', function ($q): void {
                    $q->where('status', JournalStatus::POSTED->value)
                        ->whereNull('reversed_at');
                })
                ->get(['category_id', 'amount']);

            foreach ($transactions as $trx) {
                $catId = (string) $trx->category_id;
                $actualByCategory[$catId] = bcadd(
                    $actualByCategory[$catId] ?? '0.00',
                    (string) $trx->amount,
                    2,
                );
            }
        }

        $totalPlanned = '0.00';
        $totalActual = '0.00';
        $itemBreakdowns = [];

        /** @var BudgetItem $item */
        foreach ($budget->items as $item) {
            $planned = bcadd((string) $item->planned_amount, '0.00', 2);
            $actual = $actualByCategory[$item->category_id] ?? '0.00';
            $remaining = bcsub($planned, $actual, 2);
            $usagePct = $this->calculatePercentage($actual, $planned);
            $realizationStatus = $this->resolveStatus($actual, $planned);

            $totalPlanned = bcadd($totalPlanned, $planned, 2);
            $totalActual = bcadd($totalActual, $actual, 2);

            $itemBreakdowns[] = [
                'budget_item_id' => $item->id,
                'category_id' => $item->category_id,
                'category' => $item->category !== null ? [
                    'id' => $item->category->id,
                    'name' => $item->category->name,
                    'type' => $item->category->type->value,
                ] : null,
                'description' => $item->description,
                'planned_amount' => $planned,
                'actual_amount' => $actual,
                'remaining_amount' => $remaining,
                'usage_percentage' => $usagePct,
                'realization_status' => $realizationStatus->value,
                'realization_status_label' => $realizationStatus->label(),
            ];
        }

        $totalRemaining = bcsub($totalPlanned, $totalActual, 2);
        $totalUsagePct = $this->calculatePercentage($totalActual, $totalPlanned);
        $totalStatus = $this->resolveStatus($totalActual, $totalPlanned);

        return [
            'budget_id' => $budget->id,
            'budget_number' => $budget->budget_number,
            'name' => $budget->name,
            'period_type' => $budget->period_type->value,
            'start_date' => $budget->start_date->format('Y-m-d'),
            'end_date' => $budget->end_date->format('Y-m-d'),
            'status' => $budget->status->value,
            'planned_amount' => $totalPlanned,
            'actual_amount' => $totalActual,
            'remaining_amount' => $totalRemaining,
            'usage_percentage' => $totalUsagePct,
            'realization_status' => $totalStatus->value,
            'realization_status_label' => $totalStatus->label(),
            'items' => $itemBreakdowns,
        ];
    }

    private function calculatePercentage(string $actual, string $planned): string
    {
        if (! DecimalAmount::isPositive($planned)) {
            return '0.00';
        }

        $scaled = bcmul($actual, '100', 4);

        return bcdiv($scaled, $planned, 2);
    }

    private function resolveStatus(string $actual, string $planned): BudgetRealizationStatus
    {
        if (! DecimalAmount::isPositive($planned)) {
            return DecimalAmount::isPositive($actual)
                ? BudgetRealizationStatus::OVER_BUDGET
                : BudgetRealizationStatus::ON_TRACK;
        }

        // Bandingkan nilai eksak: actual > planned -> OVER_BUDGET
        if (bccomp($actual, $planned, 2) === 1) {
            return BudgetRealizationStatus::OVER_BUDGET;
        }

        // actual * 100 >= planned * 80 -> WARNING (80% s.d. 100%)
        $actualScaled = bcmul($actual, '100', 2);
        $eightyPctThreshold = bcmul($planned, '80', 2);

        if (bccomp($actualScaled, $eightyPctThreshold, 2) >= 0) {
            return BudgetRealizationStatus::WARNING;
        }

        return BudgetRealizationStatus::ON_TRACK;
    }
}
