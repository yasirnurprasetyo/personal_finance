<?php

namespace App\Enums;

enum AssetEventType: string
{
    case ACQUISITION = 'ACQUISITION';
    case VALUE_ADJUSTMENT = 'VALUE_ADJUSTMENT';
    case DISPOSAL = 'DISPOSAL';

    public function label(): string
    {
        return match ($this) {
            self::ACQUISITION => 'Perolehan / Pengakuan Awal',
            self::VALUE_ADJUSTMENT => 'Penyesuaian Nilai',
            self::DISPOSAL => 'Pelepasan Aset',
        };
    }
}
