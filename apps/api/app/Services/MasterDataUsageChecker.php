<?php

namespace App\Services;

use App\Models\CashBankAccount;
use App\Models\PaymentMethod;
use App\Models\RelatedParty;

/**
 * Titik pemeriksaan keterkaitan master data terhadap modul transaksi keuangan mendatang.
 * Saat modul transaksi diimplementasikan, masing-masing method memeriksa relasi `transactions()`.
 */
class MasterDataUsageChecker
{
    public function isCashBankAccountUsed(CashBankAccount $account): bool
    {
        return false;
    }

    public function isRelatedPartyUsed(RelatedParty $party): bool
    {
        return false;
    }

    public function isPaymentMethodUsed(PaymentMethod $method): bool
    {
        return false;
    }
}
