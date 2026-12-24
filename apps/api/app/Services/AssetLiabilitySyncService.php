<?php

namespace App\Services;

use App\Enums\AssetStatus;
use App\Enums\JournalStatus;
use App\Enums\LiabilityEventType;
use App\Enums\LiabilityStatus;
use App\Models\Asset;
use App\Models\AssetEvent;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Liability;
use App\Models\LiabilityEvent;
use App\Support\DecimalAmount;

/**
 * Menjaga konsistensi nilai tercatat aset dan sisa kewajiban secara ketat
 * berdasarkan baris jurnal akuntansi yang berstatus POSTED dan belum dibalikkan.
 */
class AssetLiabilitySyncService
{
    public function syncAssetCarryingAmount(Asset $asset): string
    {
        $journalIds = $asset->events()
            ->whereNotNull('journal_entry_id')
            ->pluck('journal_entry_id')
            ->unique()
            ->values()
            ->all();

        $netAmount = '0.00';

        if ($journalIds !== []) {
            $lines = JournalEntryLine::query()
                ->whereIn('journal_entry_id', $journalIds)
                ->where('account_id', $asset->asset_coa_id)
                ->whereHas('journalEntry', function ($q): void {
                    $q->where('status', JournalStatus::POSTED->value)
                        ->whereNull('reversed_at');
                })
                ->get(['debit', 'credit']);

            foreach ($lines as $line) {
                $delta = bcsub((string) $line->debit, (string) $line->credit, 2);
                $netAmount = bcadd($netAmount, $delta, 2);
            }
        }

        if (bccomp($netAmount, '0.00', 2) === -1) {
            $netAmount = '0.00';
        }

        $asset->carrying_amount = $netAmount;
        $asset->save();

        return $netAmount;
    }

    public function syncLiabilityBalances(Liability $liability): string
    {
        $journalIds = $liability->events()
            ->whereNotNull('journal_entry_id')
            ->pluck('journal_entry_id')
            ->unique()
            ->values()
            ->all();

        $netOutstanding = '0.00';

        if ($journalIds !== []) {
            $lines = JournalEntryLine::query()
                ->whereIn('journal_entry_id', $journalIds)
                ->where('account_id', $liability->liability_coa_id)
                ->whereHas('journalEntry', function ($q): void {
                    $q->where('status', JournalStatus::POSTED->value)
                        ->whereNull('reversed_at');
                })
                ->get(['debit', 'credit']);

            foreach ($lines as $line) {
                $delta = bcsub((string) $line->credit, (string) $line->debit, 2);
                $netOutstanding = bcadd($netOutstanding, $delta, 2);
            }
        }

        if (bccomp($netOutstanding, '0.00', 2) === -1) {
            $netOutstanding = '0.00';
        }

        $hasActiveSettlement = $liability->events()
            ->whereIn('event_type', [
                LiabilityEventType::REPAYMENT->value,
                LiabilityEventType::LIABILITY_ADJUSTMENT->value,
            ])
            ->whereNotNull('journal_entry_id')
            ->whereHas('journalEntry', function ($q): void {
                $q->where('status', JournalStatus::POSTED->value)
                    ->whereNull('reversed_at');
            })
            ->exists();

        $liability->outstanding_amount = $netOutstanding;
        $liability->status = DecimalAmount::isZero($netOutstanding) && $hasActiveSettlement
            ? LiabilityStatus::PAID_OFF
            : LiabilityStatus::ACTIVE;
        $liability->save();

        return $netOutstanding;
    }

    public function syncAfterJournalReversal(JournalEntry $originalJournal): void
    {
        $assetEvents = AssetEvent::query()
            ->where('journal_entry_id', $originalJournal->id)
            ->with('asset')
            ->get();

        foreach ($assetEvents as $assetEvent) {
            /** @var Asset|null $asset */
            $asset = $assetEvent->asset;
            if ($asset === null) {
                continue;
            }

            if ($assetEvent->event_type->value === 'DISPOSAL' && $asset->status === AssetStatus::DISPOSED) {
                $asset->status = AssetStatus::ACTIVE;
                $asset->disposed_at = null;
                $asset->disposal_notes = null;
                $asset->save();
            }

            $this->syncAssetCarryingAmount($asset);
        }

        $liabilityEvents = LiabilityEvent::query()
            ->where('journal_entry_id', $originalJournal->id)
            ->with('liability')
            ->get();

        foreach ($liabilityEvents as $liabilityEvent) {
            /** @var Liability|null $liability */
            $liability = $liabilityEvent->liability;
            if ($liability !== null) {
                $this->syncLiabilityBalances($liability);
            }
        }
    }
}
