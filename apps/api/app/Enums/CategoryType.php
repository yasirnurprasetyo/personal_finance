<?php

namespace App\Enums;

enum CategoryType: string
{
    case INCOME = 'INCOME';
    case EXPENSE = 'EXPENSE';

    public function label(): string
    {
        return match ($this) {
            self::INCOME => 'Pemasukan',
            self::EXPENSE => 'Pengeluaran',
        };
    }

    public function expectedAccountType(): AccountType
    {
        return match ($this) {
            self::INCOME => AccountType::INCOME,
            self::EXPENSE => AccountType::EXPENSE,
        };
    }

    public function isCompatibleWithAccountType(AccountType $accountType): bool
    {
        return $this->expectedAccountType() === $accountType;
    }
}
