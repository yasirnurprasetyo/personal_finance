<?php

namespace App\Enums;

enum AccountType: string
{
    case ASSET = 'ASSET';
    case LIABILITY = 'LIABILITY';
    case EQUITY = 'EQUITY';
    case INCOME = 'INCOME';
    case EXPENSE = 'EXPENSE';

    public function label(): string
    {
        return match ($this) {
            self::ASSET => 'Aset',
            self::LIABILITY => 'Liabilitas',
            self::EQUITY => 'Ekuitas',
            self::INCOME => 'Pendapatan',
            self::EXPENSE => 'Beban',
        };
    }

    public function expectedNormalBalance(): NormalBalance
    {
        return match ($this) {
            self::ASSET, self::EXPENSE => NormalBalance::DEBIT,
            self::LIABILITY, self::EQUITY, self::INCOME => NormalBalance::CREDIT,
        };
    }

    public function matchesNormalBalance(NormalBalance $normalBalance): bool
    {
        return $this->expectedNormalBalance() === $normalBalance;
    }
}
