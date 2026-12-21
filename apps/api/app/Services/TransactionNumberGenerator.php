<?php

namespace App\Services;

use App\Models\TransactionSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransactionNumberGenerator
{
    /**
     * Menghasilkan nomor transaksi berurutan TRX-YYYY-000001 per (workspace_id, year)
     * dengan penguncian baris di dalam DB::transaction() aktif.
     */
    public function nextNumber(string $workspaceId, int $year): string
    {
        $sequence = $this->acquireLockedSequence($workspaceId, $year);
        $sequence->last_number++;
        $sequence->save();

        return sprintf('TRX-%04d-%06d', $year, $sequence->last_number);
    }

    private function acquireLockedSequence(string $workspaceId, int $year): TransactionSequence
    {
        $sequence = TransactionSequence::query()
            ->where('workspace_id', $workspaceId)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if ($sequence !== null) {
            return $sequence;
        }

        $now = now();
        DB::table('transaction_sequences')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'workspace_id' => $workspaceId,
            'year' => $year,
            'last_number' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var TransactionSequence $locked */
        $locked = TransactionSequence::query()
            ->where('workspace_id', $workspaceId)
            ->where('year', $year)
            ->lockForUpdate()
            ->firstOrFail();

        return $locked;
    }
}
