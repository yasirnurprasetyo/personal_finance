<?php

namespace App\Services;

use App\Models\BudgetSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BudgetNumberGenerator
{
    public function nextNumber(string $workspaceId, int $year): string
    {
        $sequence = $this->acquireLockedSequence($workspaceId, $year);
        $sequence->last_number++;
        $sequence->save();

        return sprintf('BDG-%04d-%06d', $year, $sequence->last_number);
    }

    private function acquireLockedSequence(string $workspaceId, int $year): BudgetSequence
    {
        $sequence = BudgetSequence::query()
            ->where('workspace_id', $workspaceId)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if ($sequence !== null) {
            return $sequence;
        }

        $now = now();
        DB::table('budget_sequences')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'workspace_id' => $workspaceId,
            'year' => $year,
            'last_number' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var BudgetSequence $locked */
        $locked = BudgetSequence::query()
            ->where('workspace_id', $workspaceId)
            ->where('year', $year)
            ->lockForUpdate()
            ->firstOrFail();

        return $locked;
    }
}
