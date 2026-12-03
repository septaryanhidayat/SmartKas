<?php

declare(strict_types=1);

namespace App\Enums;

enum CashTransactionType: string
{
    case INCOME = 'income';
    case EXPENSE = 'expense';

    public function label(): string
    {
        return match ($this) {
            self::INCOME => 'Pemasukan Non-Siswa / Umum',
            self::EXPENSE => 'Pengeluaran Kas Langsung',
        };
    }
}
