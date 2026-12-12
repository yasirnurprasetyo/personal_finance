<?php

namespace App\Enums;

enum WorkspaceType: string
{
    case PERSONAL = 'PERSONAL';
    case FAMILY = 'FAMILY';
    case SHARED = 'SHARED';

    public function label(): string
    {
        return match ($this) {
            self::PERSONAL => 'Personal',
            self::FAMILY => 'Family',
            self::SHARED => 'Shared',
        };
    }
}
