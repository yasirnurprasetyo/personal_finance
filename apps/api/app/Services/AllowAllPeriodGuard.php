<?php

namespace App\Services;

use App\Contracts\AccountingPeriodGuard;
use App\Models\Workspace;
use Carbon\CarbonInterface;

/**
 * Implementasi sementara sebelum Phase 10 (Financial Period Closing):
 * mengizinkan seluruh tanggal posting sambil menjaga titik integrasi tetap bersih.
 */
class AllowAllPeriodGuard implements AccountingPeriodGuard
{
    public function assertDateIsPostable(Workspace $workspace, CarbonInterface $journalDate): void
    {
        // Period closing enforcement akan diimplementasikan pada Phase 10.
    }
}
