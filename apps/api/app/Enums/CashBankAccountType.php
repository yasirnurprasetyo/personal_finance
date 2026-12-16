<?php

namespace App\Enums;

enum CashBankAccountType: string
{
    case CASH = 'CASH';
    case BANK = 'BANK';
    case E_WALLET = 'E_WALLET';

    public function label(): string
    {
        return match ($this) {
            self::CASH => 'Kas Tunai',
            self::BANK => 'Bank',
            self::E_WALLET => 'Dompet Digital',
        };
    }
}
