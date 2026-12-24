<?php

namespace App\Enums;

enum LiabilityEventType: string
{
    case INITIAL_RECOGNITION = 'INITIAL_RECOGNITION';
    case REPAYMENT = 'REPAYMENT';
    case LIABILITY_ADJUSTMENT = 'LIABILITY_ADJUSTMENT';

    public function label(): string
    {
        return match ($this) {
            self::INITIAL_RECOGNITION => 'Pengakuan Awal Kewajiban',
            self::REPAYMENT => 'Pembayaran Pokok / Bunga',
            self::LIABILITY_ADJUSTMENT => 'Penyesuaian Kewajiban',
        };
    }
}
