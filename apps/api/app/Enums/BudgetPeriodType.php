<?php

namespace App\Enums;

enum BudgetPeriodType: string
{
    case MONTHLY = 'MONTHLY';
    case YEARLY = 'YEARLY';

    public function label(): string
    {
        return match ($this) {
            self::MONTHLY => 'Bulanan',
            self::YEARLY => 'Tahunan',
        };
    }
}
