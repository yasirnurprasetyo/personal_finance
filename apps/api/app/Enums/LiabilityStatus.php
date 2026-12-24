<?php

namespace App\Enums;

enum LiabilityStatus: string
{
    case ACTIVE = 'ACTIVE';
    case PAID_OFF = 'PAID_OFF';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Aktif',
            self::PAID_OFF => 'Lunas',
        };
    }
}
