<?php

namespace App\Enums;

enum SavingsContributionStatus: string
{
    case VALID = 'VALID';
    case CANCELLED = 'CANCELLED';
    case INVALIDATED_BY_REVERSAL = 'INVALIDATED_BY_REVERSAL';

    public function label(): string
    {
        return match ($this) {
            self::VALID => 'Sah',
            self::CANCELLED => 'Dibatalkan',
            self::INVALIDATED_BY_REVERSAL => 'Tidak Valid (Transfer Dibalikkan)',
        };
    }
}
