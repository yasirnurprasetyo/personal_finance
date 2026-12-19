<?php

namespace App\Contracts;

use App\Models\Workspace;
use Carbon\CarbonInterface;

/**
 * Kontrak integrasi validasi periode akuntansi sebelum jurnal diposting.
 *
 * Pada Phase 10 (Financial Period Closing), implementasi kontrak ini akan
 * memeriksa apakah tanggal jurnal (`journal_date` dalam zona waktu Asia/Jakarta)
 * berada pada periode yang masih terbuka (`OPEN`) di workspace terkait,
 * dan melempar ValidationException bila periode berstatus `CLOSED`.
 */
interface AccountingPeriodGuard
{
    public function assertDateIsPostable(Workspace $workspace, CarbonInterface $journalDate): void;
}
