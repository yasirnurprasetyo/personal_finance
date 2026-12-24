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
        return $account->directTransactions()->exists()
            || $account->outgoingTransfers()->exists()
            || $account->incomingTransfers()->exists()
            || $account->assetEvents()->exists()
            || $account->liabilityEvents()->exists();
    }

    public function isRelatedPartyUsed(RelatedParty $party): bool
    {
        return $party->transactions()->exists()
            || $party->assets()->exists()
            || $party->liabilities()->exists();
    }

    public function isPaymentMethodUsed(PaymentMethod $method): bool
    {
        return $method->transactions()->exists();
    }
}
