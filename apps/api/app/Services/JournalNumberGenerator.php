<?php

namespace App\Services;

use App\Models\JournalSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class JournalNumberGenerator
{
    /**
     * Menghasilkan nomor jurnal berurutan per (workspace_id, year) dengan penguncian baris.
     * Wajib dipanggil di dalam DB::transaction() aktif agar nomor ikut di-rollback jika posting gagal.
     */
    public function nextNumber(string $workspaceId, int $year): string
    {
        $sequence = $this->acquireLockedSequence($workspaceId, $year);
        $sequence->last_number++;
        $sequence->save();

        return sprintf('JRN-%04d-%06d', $year, $sequence->last_number);
    }

    private function acquireLockedSequence(string $workspaceId, int $year): JournalSequence
    {
        $sequence = JournalSequence::query()
            ->where('workspace_id', $workspaceId)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if ($sequence !== null) {
            return $sequence;
        }

        $now = now();
        DB::table('journal_sequences')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'workspace_id' => $workspaceId,
            'year' => $year,
            'last_number' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var JournalSequence $locked */
        $locked = JournalSequence::query()
            ->where('workspace_id', $workspaceId)
            ->where('year', $year)
            ->lockForUpdate()
            ->firstOrFail();

        return $locked;
    }
}
