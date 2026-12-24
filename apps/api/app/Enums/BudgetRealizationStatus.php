<?php

namespace App\Enums;

enum BudgetRealizationStatus: string
{
    case ON_TRACK = 'ON_TRACK';
    case WARNING = 'WARNING';
    case OVER_BUDGET = 'OVER_BUDGET';

    public function label(): string
    {
        return match ($this) {
            self::ON_TRACK => 'Sesuai Rencana',
            self::WARNING => 'Mendekati Batas',
            self::OVER_BUDGET => 'Melebihi Anggaran',
        };
    }
}
