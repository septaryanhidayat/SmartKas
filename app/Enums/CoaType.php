<?php

declare(strict_types=1);

namespace App\Enums;

enum CoaType: string
{
    case ASSET = 'asset';
    case LIABILITY = 'liability';
    case NET_ASSET = 'net_asset';
    case REVENUE = 'revenue';
    case EXPENSE = 'expense';

    public function label(): string
    {
        return match ($this) {
            self::ASSET => 'Aset (Aktiva)',
            self::LIABILITY => 'Kewajiban (Liabilitas)',
            self::NET_ASSET => 'Aset Neto / Ekuitas',
            self::REVENUE => 'Pendapatan',
            self::EXPENSE => 'Beban / Pengeluaran',
        };
    }

    public function defaultNormalBalance(): NormalBalance
    {
        return match ($this) {
            self::ASSET, self::EXPENSE => NormalBalance::DEBIT,
            self::LIABILITY, self::NET_ASSET, self::REVENUE => NormalBalance::CREDIT,
        };
    }
}
