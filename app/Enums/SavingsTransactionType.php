<?php

declare(strict_types=1);

namespace App\Enums;

enum SavingsTransactionType: string
{
    case DEPOSIT = 'deposit';
    case WITHDRAWAL = 'withdrawal';
    case OPENING_BALANCE = 'opening_balance';

    public function label(): string
    {
        return match ($this) {
            self::DEPOSIT => 'Setoran Tabungan',
            self::WITHDRAWAL => 'Penarikan Tabungan',
            self::OPENING_BALANCE => 'Saldo Awal Tabungan',
        };
    }
}
