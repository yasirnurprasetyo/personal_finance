<?php

namespace App\Enums;

enum SavingsGoalStatus: string
{
    case ACTIVE = 'ACTIVE';
    case PAUSED = 'PAUSED';
    case COMPLETED = 'COMPLETED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Aktif',
            self::PAUSED => 'Dijeda',
            self::COMPLETED => 'Tercapai',
            self::CANCELLED => 'Dibatalkan',
        };
    }
}
