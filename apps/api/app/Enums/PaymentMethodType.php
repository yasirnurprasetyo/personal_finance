<?php

namespace App\Enums;

enum PaymentMethodType: string
{
    case CASH = 'CASH';
    case BANK_TRANSFER = 'BANK_TRANSFER';
    case DEBIT_CARD = 'DEBIT_CARD';
    case CREDIT_CARD = 'CREDIT_CARD';
    case E_WALLET = 'E_WALLET';
    case OTHER = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::CASH => 'Tunai',
            self::BANK_TRANSFER => 'Transfer Bank',
            self::DEBIT_CARD => 'Kartu Debit',
            self::CREDIT_CARD => 'Kartu Kredit',
            self::E_WALLET => 'Dompet Digital',
            self::OTHER => 'Lainnya',
        };
    }
}
