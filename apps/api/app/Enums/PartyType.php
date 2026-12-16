<?php

namespace App\Enums;

enum PartyType: string
{
    case CUSTOMER = 'CUSTOMER';
    case SUPPLIER = 'SUPPLIER';
    case EMPLOYEE = 'EMPLOYEE';
    case OTHER = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::CUSTOMER => 'Pelanggan',
            self::SUPPLIER => 'Pemasok',
            self::EMPLOYEE => 'Karyawan',
            self::OTHER => 'Lainnya',
        };
    }
}
