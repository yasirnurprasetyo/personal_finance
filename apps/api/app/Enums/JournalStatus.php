<?php

namespace App\Enums;

enum JournalStatus: string
{
    case DRAFT = 'DRAFT';
    case POSTED = 'POSTED';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::POSTED => 'Posted',
        };
    }

    public function isEditable(): bool
    {
        return $this === self::DRAFT;
    }
}
