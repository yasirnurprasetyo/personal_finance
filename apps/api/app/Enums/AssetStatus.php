<?php

namespace App\Enums;

enum AssetStatus: string
{
    case ACTIVE = 'ACTIVE';
    case DISPOSED = 'DISPOSED';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Aktif',
            self::DISPOSED => 'Dilepas / Dihapusbukukan',
        };
    }
}
